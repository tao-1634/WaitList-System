<?php

namespace App\Http\Controllers\Staff;

use App\Enums\DartsGame;
use App\Enums\GameType;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Controllers\DartDisplayController;
use App\Models\DartScore;
use App\Models\Reservation;
use App\Models\User;
use App\Services\MemberQr;
use App\Services\RankingService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ダーツのスコア入力（スタッフ専用）。
 */
class ScoreController extends Controller
{
    /** 入力できるラウンド数の上限（保存する本数 999本以内） */
    private const MAX_ROUNDS = 333;

    /** まとめて記録できる人数の上限（ダーツマシン1台で一緒に投げられる人数より多めに） */
    private const MAX_PLAYERS = 8;

    public function index(Request $request, MemberQr $qr): View
    {
        // 電源が入らない台の横に置く、点数の表示画面（盤タップの中にURLとQRコードを出す）
        $displayUrl = DartDisplayController::url();

        return view('staff.scores.index', [
            'displayUrl' => $displayUrl,
            'displayQrSvg' => $qr->forText($displayUrl),
            'games' => DartsGame::available(),
            'candidates' => $this->candidates(),
            'selectedPlayers' => $this->oldPlayers($request),
            'duplicates' => session('duplicates') ?? (session('duplicate') ? [session('duplicate')] : []),
            'scores' => DartScore::query()->with(['user:id,nickname', 'recorder:id,nickname'])->latest('id')->paginate(30),
        ]);
    }

    /**
     * 入力エラーや「直前に記録があります」の確認で戻ってきたときに、選んでいた人と入れていた数字をそのまま出す。
     * 送られてきた値は数字とは限らない（配列を送りつけることもできる）ので、数字のものだけを使う。
     * 1人ずつの形（player_id・rounds・remaining_points）で送られてきたとき（更新前の画面を開いたままのタブレットなど）も、1行にして出す。
     *
     * @return list<array{id: int, nickname: string, rounds: ?string, remaining_points: ?string}>
     */
    private function oldPlayers(Request $request): array
    {
        $rows = $request->old('players');

        if (! is_array($rows)) {
            $rows = is_numeric($request->old('player_id'))
                ? [['id' => $request->old('player_id'), 'rounds' => $request->old('rounds'), 'remaining_points' => $request->old('remaining_points')]]
                : [];
        }

        $rows = array_values(array_filter(
            array_slice($rows, 0, self::MAX_PLAYERS),
            fn ($row) => is_array($row) && is_numeric($row['id'] ?? null),
        ));

        $users = $rows === [] ? collect() : $this->guests()->whereKey(array_map(fn ($row) => (int) $row['id'], $rows))->get()->keyBy('id');
        $number = fn ($value) => is_numeric($value) ? (string) $value : null;

        $result = [];
        foreach ($rows as $row) {
            $user = $users->get((int) $row['id']);
            if ($user === null || isset($result[$user->id])) {
                continue;
            }
            $result[$user->id] = [
                'id' => $user->id,
                'nickname' => $user->nickname,
                'rounds' => $number($row['rounds'] ?? null),
                'remaining_points' => $number($row['remaining_points'] ?? null),
            ];
        }

        return array_values($result);
    }

    /**
     * 会員証QRの中身から、だれの会員証かを調べる（スコア入力の画面のカメラが使う）。
     */
    public function player(Request $request): JsonResponse
    {
        // この店の会員証ではないQR（ほかのサイトのQRコードなど）は、どれも同じメッセージで返す。
        // スタッフのアカウントのQRも、スコアを記録できないので同じ扱い。
        $invalid = response()->json(['ok' => false, 'message' => '無効なQRコードです。'], 422);

        // $request->validate() に任せると、Laravelの英語のメッセージがそのまま画面に出てしまうので、自分で返す
        $code = $request->input('code');
        if (! is_string($code) || trim($code) === '' || mb_strlen($code) > 100) {
            return $invalid;
        }

        $player = $this->guests()->where('qr_token', trim($code))->first();

        if ($player === null) {
            return $invalid;
        }

        return response()->json(['ok' => true, 'id' => $player->id, 'nickname' => $player->nickname]);
    }

    public function store(Request $request, RankingService $ranking): RedirectResponse
    {
        // いまの画面は、選んだ人（1人でも何人でも）を players[] で送ってくる
        if ($request->has('players')) {
            return $this->storeMany($request, $ranking);
        }

        // 以下は、1人ずつの形（player_id）で送られてきたとき（更新前の画面を開いたままの端末など）
        $data = $this->validateScore($request, DartsGame::available());
        $player = $this->findPlayer($request);

        // 「直前に記録があります」の確認で「それでも記録する」を押したとき、その人のIDが送られてくる。
        // 確認したのと別の人を選び直していたら、確認はやり直し（IDが一致するときだけ確認を省く）。
        // 配列などが送られてきたときは、確認していないものとして扱う。
        $confirmFor = $request->input('confirm_duplicate_for');
        $confirmed = is_scalar($confirmFor) && (string) $confirmFor === (string) $player->id;

        $result = DB::transaction(function () use ($data, $player, $request, $confirmed) {
            // 2台のタブレットで同時に「記録する」を押しても、1つずつ順番に処理させる。
            // 2台目は、1台目が保存した記録を「直前の記録」として見つけて、確認を出す。
            User::query()->whereKey($player->id)->lockForUpdate()->first();

            if (! $confirmed && ($recent = $this->recentScoreOf($player))) {
                return $recent;
            }

            $score = new DartScore($data);
            $score->user()->associate($player);
            $score->recorder()->associate($request->user());
            $score->save();

            return $score;
        });

        // 直前の記録が見つかった（まだ保存していない）。入力した内容を残したまま、確認を出して戻す
        if (! $result->wasRecentlyCreated) {
            return redirect()->route('staff.scores.index')->withInput()->with('duplicate', [
                'player_id' => $player->id,
                'nickname' => $player->nickname,
                'score_id' => $result->id,
                'minutes_ago' => (int) $result->created_at->diffInMinutes(now(), true),
                'summary' => sprintf('%s・%dラウンド・残り%d・PPD %.2f', $result->game->label(), $result->rounds(), $result->remaining_points, $result->ppd),
            ]);
        }

        $rank = $ranking->entryOf($player)['rank'];

        return redirect()->route('staff.scores.index')->with(
            'status',
            sprintf('%s様の記録を保存しました（%s・PPD %.2f・現在%d位）。', $player->nickname, $result->game->label(), $result->ppd, $rank),
        );
    }

    /**
     * 同じ台で一緒に投げた何人かの記録を、まとめて保存する。
     * ゲームは全員共通。ラウンド数・残りの点数は1人ずつ。
     * 1人でも入力ミスや「直前に記録があります」があれば、だれの記録も保存しない（全員そろって保存するか、しないか）。
     */
    private function storeMany(Request $request, RankingService $ranking): RedirectResponse
    {
        $games = DartsGame::available();
        $labels = implode(' / ', array_map(fn (DartsGame $g) => $g->label(), $games));
        $game = DartsGame::from((int) $request->validate(
            ['game' => ['required', 'integer', Rule::in(array_column($games, 'value'))]],
            ['game' => "ゲーム（{$labels}）を選んでください。"],
        )['game']);

        $rows = $this->validatePlayers($request, $game);

        // 「それでも記録する」を押したとき、確認した人たちのIDが送られてくる。確認していない人の分は、もう一度確認する。
        $confirmFor = $request->input('confirm_duplicate_for');
        $confirmed = collect(is_array($confirmFor) ? $confirmFor : [$confirmFor])
            ->filter(fn ($id) => is_scalar($id))
            ->map(fn ($id) => (string) $id)
            ->all();

        $result = DB::transaction(function () use ($rows, $request, $confirmed) {
            // 2台のタブレットで同時に記録しても、1つずつ順番に処理させる（1人のときと同じ）。
            // 何人かをまとめてロックするときは、IDの小さい順に。順番がばらばらだと、おたがいに待ち続けることがある。
            User::query()->whereKey(array_map(fn (array $r) => $r['player']->id, $rows))->orderBy('id')->lockForUpdate()->get();

            $recent = [];
            foreach ($rows as $row) {
                if (! in_array((string) $row['player']->id, $confirmed, true) && ($score = $this->recentScoreOf($row['player']))) {
                    $recent[] = ['player' => $row['player'], 'score' => $score];
                }
            }
            if ($recent !== []) {
                return ['recent' => $recent];
            }

            return ['saved' => array_map(function (array $row) use ($request) {
                $score = new DartScore($row['data']);
                $score->user()->associate($row['player']);
                $score->recorder()->associate($request->user());
                $score->save();

                return $score;
            }, $rows)];
        });

        // 直前の記録がある人がいた（だれの分もまだ保存していない）。入力した内容を残したまま、確認を出して戻す
        if (isset($result['recent'])) {
            return redirect()->route('staff.scores.index')->withInput()->with('duplicates', array_map(fn (array $r) => [
                'player_id' => $r['player']->id,
                'nickname' => $r['player']->nickname,
                'score_id' => $r['score']->id,
                'minutes_ago' => (int) $r['score']->created_at->diffInMinutes(now(), true),
                'summary' => sprintf('%s・%dラウンド・残り%d・PPD %.2f', $r['score']->game->label(), $r['score']->rounds(), $r['score']->remaining_points, $r['score']->ppd),
            ], $result['recent']));
        }

        // 全員を保存してから順位を出す（一緒に投げた人どうしの順位も反映される）
        $parts = array_map(
            fn (DartScore $s) => sprintf('%s様（PPD %.2f・現在%d位）', $s->user->nickname, $s->ppd, $ranking->entryOf($s->user)['rank']),
            $result['saved'],
        );

        return redirect()->route('staff.scores.index')->with(
            'status',
            sprintf('%sの記録を保存しました（%s）。', implode('、', $parts), $game->label()),
        );
    }

    /**
     * まとめて記録するときの、1人ずつの入力チェック。
     * エラーのメッセージには、だれの分かが分かるようにニックネームを付ける。
     *
     * @return list<array{player: User, data: array{game: int, darts_thrown: int, remaining_points: int}}>
     */
    private function validatePlayers(Request $request, DartsGame $game): array
    {
        $choose = 'プレイした人を選ぶか、会員証QRを読み取ってください。';
        $rows = $request->input('players');

        if (! is_array($rows) || $rows === []) {
            throw ValidationException::withMessages(['players' => $choose]);
        }
        if (count($rows) > self::MAX_PLAYERS) {
            throw ValidationException::withMessages(['players' => 'まとめて記録できるのは'.self::MAX_PLAYERS.'人までです。']);
        }

        $ids = [];
        foreach ($rows as $row) {
            $id = is_array($row) ? ($row['id'] ?? null) : null;
            // 数字だけ（"1e3" や " 1" のような書き方は受け付けない）
            if ((! is_string($id) && ! is_int($id)) || ! preg_match('/\A[1-9][0-9]{0,18}\z/', (string) $id)) {
                throw ValidationException::withMessages(['players' => $choose]);
            }
            $ids[] = (int) $id;
        }
        if (count(array_unique($ids)) !== count($ids)) {
            throw ValidationException::withMessages(['players' => '同じ人が2回選ばれています。選び直してください。']);
        }

        // スタッフのアカウントには記録できない
        $players = $this->guests()->whereKey($ids)->get()->keyBy('id');
        if ($players->count() !== count($ids)) {
            throw ValidationException::withMessages(['players' => $choose]);
        }

        $errors = [];
        $result = [];
        foreach (array_values($rows) as $i => $row) {
            $player = $players->get($ids[$i]);
            try {
                $data = $this->checkNumbers($game, $row['rounds'] ?? null, $row['remaining_points'] ?? null);
                $result[] = ['player' => $player, 'data' => $data];
            } catch (ValidationException $e) {
                foreach ($e->errors() as $field => $messages) {
                    $errors["players.{$i}.{$field}"] = array_map(fn ($m) => "{$player->nickname}様：{$m}", $messages);
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $result;
    }

    /**
     * その人の、直前（config の score_duplicate_minutes 分以内）の記録。なければ null。
     */
    private function recentScoreOf(User $player): ?DartScore
    {
        $minutes = (int) config('ticket.score_duplicate_minutes');

        if ($minutes <= 0) {
            return null;
        }

        return DartScore::query()
            ->where('user_id', $player->id)
            ->where('created_at', '>=', now()->subMinutes($minutes))
            ->latest('id')
            ->first();
    }

    public function edit(DartScore $score): View
    {
        return view('staff.scores.edit', [
            'score' => $score->load('user:id,nickname'),
            // 選べるゲーム＋この記録のゲーム（501だった過去の記録を直すときに、501のまま保存できるように）
            'games' => $this->gamesFor($score),
        ]);
    }

    public function update(Request $request, DartScore $score): RedirectResponse
    {
        // プレイした人は変えられない（まちがえたときは、消して入れ直す）
        $score->update($this->validateScore($request, $this->gamesFor($score)));

        return redirect()->route('staff.scores.index')->with('status', "記録（No.{$score->id}）を修正しました。");
    }

    /**
     * 記録を直すときに選べるゲーム。いま選べるゲームに、その記録のゲームを足す。
     *
     * @return list<DartsGame>
     */
    private function gamesFor(DartScore $score): array
    {
        $games = DartsGame::available();

        return in_array($score->game, $games, true)
            ? $games
            : array_values(array_filter(DartsGame::cases(), fn (DartsGame $g) => in_array($g, $games, true) || $g === $score->game));
    }

    public function destroy(DartScore $score): RedirectResponse
    {
        $score->delete();

        return redirect()->route('staff.scores.index')->with('status', "記録（No.{$score->id}）を削除しました。");
    }

    /**
     * スコアの入力チェック。
     *
     * @param  list<DartsGame>  $games  選べるゲーム
     *                                  スタッフはラウンド数（rounds）を入力する。保存する本数は ラウンド数 × 3（PPDの計算は本数のまま）。
     * @return array{game: int, darts_thrown: int, remaining_points: int}
     */
    private function validateScore(Request $request, array $games): array
    {
        $labels = implode(' / ', array_map(fn (DartsGame $g) => $g->label(), $games));

        $game = DartsGame::from((int) $request->validate(
            ['game' => ['required', 'integer', Rule::in(array_column($games, 'value'))]],
            ['game' => "ゲーム（{$labels}）を選んでください。"],
        )['game']);

        return $this->checkNumbers($game, $request->input('rounds'), $request->input('remaining_points'));
    }

    /**
     * ラウンド数と残りの点数のチェック（1人分）。エラーは rounds / remaining_points のキーで返す。
     *
     * @return array{game: int, darts_thrown: int, remaining_points: int}
     */
    private function checkNumbers(DartsGame $game, mixed $rounds, mixed $remaining): array
    {
        $data = validator(['rounds' => $rounds, 'remaining_points' => $remaining], [
            'rounds' => ['required', 'integer', 'between:1,'.self::MAX_ROUNDS],
            'remaining_points' => ['required', 'integer', 'min:0'],
        ], [
            'rounds' => 'ラウンド数は、1〜'.self::MAX_ROUNDS.'の数字で入力してください。',
            'remaining_points' => '残りの点数は、0以上の数字で入力してください。',
        ])->validate();

        $rounds = (int) $data['rounds'];
        $darts = $rounds * DartScore::DARTS_PER_ROUND;
        $remaining = (int) $data['remaining_points'];

        if ($remaining > $game->startPoints()) {
            throw ValidationException::withMessages([
                'remaining_points' => "残りの点数は、{$game->label()}以下で入力してください。",
            ]);
        }

        // ありえない数字（入力ミス）をはじく。1投で取れるのは最大60点（1ラウンド180点）。
        $scored = DartScore::pointsScored($game, $remaining);
        if ($scored > $darts * DartScore::MAX_POINTS_PER_DART) {
            throw ValidationException::withMessages([
                'rounds' => "{$rounds}ラウンドで{$scored}点は取れません（1ラウンドの最大は".(DartScore::DARTS_PER_ROUND * DartScore::MAX_POINTS_PER_DART).'点）。ラウンド数と残りの点数を確認してください。',
            ]);
        }

        return ['game' => $game->value, 'darts_thrown' => $darts, 'remaining_points' => $remaining];
    }

    /**
     * フォームで送られてきたID（player_id）から、プレイした人を探す。
     * IDは、画面のボタンか会員証QRの読み取りで決まる（手入力はできない）。
     */
    private function findPlayer(Request $request): User
    {
        $message = 'プレイした人を選ぶか、会員証QRを読み取ってください。';

        $id = $request->validate(['player_id' => ['required', 'integer']], ['player_id' => $message])['player_id'];

        // スタッフのアカウントには記録できない
        return $this->guests()->find($id)
            ?? throw ValidationException::withMessages(['player_id' => $message]);
    }

    /**
     * 参加者（スタッフではないアカウント）だけを対象にした検索。
     *
     * @return Builder<User>
     */
    private function guests(): Builder
    {
        return User::query()->where('role', UserRole::Guest);
    }

    /**
     * 選びやすいように、「いまダーツをプレイ中」「さっき退店した」組の人をボタンで出す。
     * 退店した組は、退店してから config('ticket.score_candidate_after_leave_minutes') 分たつとボタンから消す
     * （一覧が長くなって邪魔になるため。消えた人も、会員証QRを読み取れば記録できる）。
     * 代表者のあとに、その組の同行者（同行者用QRコードで参加した人）も並べる。プレイ中の組を先に並べる。
     *
     * それぞれに、今回の来店（入店してから）で記録した回数と、最後に記録した時刻をつける。
     * ほかのスタッフがもう記録したかどうかを、選ぶ前に確かめられるようにするため。
     *
     * @return Collection<int, array{id: int, nickname: string, playing: bool, table: ?int, recorded: int, last_recorded_at: ?CarbonInterface, recent: bool}>
     */
    private function candidates(): Collection
    {
        $leaveMinutes = max(0, (int) config('ticket.score_candidate_after_leave_minutes'));

        $reservations = Reservation::query()
            ->with(['user:id,nickname', 'companions:id,nickname'])
            ->where('game_type', GameType::Darts)
            ->where(fn (Builder $q) => $q
                ->where('status', ReservationStatus::Entering)
                // 退店した組は、退店してから決めた分数のあいだだけ出す（退店日時がない古いデータは出さない）
                ->orWhere(fn (Builder $q) => $q
                    ->where('status', ReservationStatus::Leaving)
                    ->where('checked_out_at', '>', now()->subMinutes($leaveMinutes))))
            ->latest('checked_in_at')
            ->limit(12)
            ->get();

        $people = $reservations->flatMap(function (Reservation $r) {
            $playing = $r->status === ReservationStatus::Entering;

            return collect([$r->user])->concat($r->companions)->map(fn (User $u) => [
                'user' => $u,
                'playing' => $playing,
                // プレイ中の組の台（例：「台2」）。同じ台の人をまとめて選べるように、ボタンに出して台の順に並べる
                'table' => $playing ? $r->table_no : null,
                'since' => $r->checked_in_at,
            ]);
        })
            // プレイ中が先（台の番号の順。台が未設定の組はプレイ中の最後）、そのあと退店した組（新しい順のまま）
            ->sortBy(fn (array $p) => $p['playing'] ? [0, $p['table'] ?? PHP_INT_MAX] : [1, 0])
            ->unique(fn (array $p) => $p['user']->id)
            ->values();

        // 候補の人たちの記録を、まとめて1回で読み込む（1人ずつ問い合わせると遅くなるため）
        $scores = $people->isEmpty() ? collect() : DartScore::query()
            ->whereIn('user_id', $people->map(fn (array $p) => $p['user']->id))
            ->where('created_at', '>=', $people->min('since'))
            ->get(['user_id', 'created_at'])
            ->groupBy('user_id');

        $minutes = (int) config('ticket.score_duplicate_minutes');

        return $people->map(function (array $p) use ($scores, $minutes) {
            // 今回の来店（入店してから）の記録だけを数える
            $mine = $scores->get($p['user']->id, collect())->filter(fn (DartScore $s) => $s->created_at->gte($p['since']));
            $last = $mine->max('created_at');

            return [
                'id' => $p['user']->id,
                'nickname' => $p['user']->nickname,
                'playing' => $p['playing'],
                'table' => $p['table'],
                'recorded' => $mine->count(),
                'last_recorded_at' => $last,
                // 保存するときに「直前に記録があります」と確認が出る人
                'recent' => $last !== null && $minutes > 0 && $last->gte(now()->subMinutes($minutes)),
            ];
        });
    }
}
