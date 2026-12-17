<?php

namespace App\Http\Controllers\Staff;

use App\Enums\DartsGame;
use App\Enums\GameType;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\DartScore;
use App\Models\Reservation;
use App\Models\User;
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

    public function index(Request $request): View
    {
        // 入力エラーで戻ってきたときに、選んでいた人をそのまま表示する。
        // 送られてきた値は数字とは限らない（player_id[]=1 のように配列を送りつけることもできる）。
        // 配列のまま find() に渡すと「複数件の検索」になって画面が500エラーになるので、数字のときだけ使う。
        $selectedId = $request->old('player_id');

        return view('staff.scores.index', [
            'games' => DartsGame::available(),
            'candidates' => $this->candidates(),
            'selectedPlayer' => is_numeric($selectedId) ? $this->guests()->find((int) $selectedId) : null,
            'scores' => DartScore::query()->with(['user:id,nickname', 'recorder:id,nickname'])->latest('id')->paginate(30),
        ]);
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
     * スタッフはラウンド数（rounds）を入力する。保存する本数は ラウンド数 × 3（PPDの計算は本数のまま）。
     *
     * @return array{game: int, darts_thrown: int, remaining_points: int}
     */
    private function validateScore(Request $request, array $games): array
    {
        $labels = implode(' / ', array_map(fn (DartsGame $g) => $g->label(), $games));

        $data = $request->validate([
            'game' => ['required', 'integer', Rule::in(array_column($games, 'value'))],
            'rounds' => ['required', 'integer', 'between:1,'.self::MAX_ROUNDS],
            'remaining_points' => ['required', 'integer', 'min:0'],
        ], [
            'game' => "ゲーム（{$labels}）を選んでください。",
            'rounds' => 'ラウンド数は、1〜'.self::MAX_ROUNDS.'の数字で入力してください。',
            'remaining_points' => '残りの点数は、0以上の数字で入力してください。',
        ]);

        $game = DartsGame::from((int) $data['game']);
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
     * 代表者のあとに、その組の同行者（同行者用QRコードで参加した人）も並べる。プレイ中の組を先に並べる。
     *
     * それぞれに、今回の来店（入店してから）で記録した回数と、最後に記録した時刻をつける。
     * ほかのスタッフがもう記録したかどうかを、選ぶ前に確かめられるようにするため。
     *
     * @return Collection<int, array{id: int, nickname: string, playing: bool, recorded: int, last_recorded_at: ?CarbonInterface, recent: bool}>
     */
    private function candidates(): Collection
    {
        $reservations = Reservation::query()
            ->with(['user:id,nickname', 'companions:id,nickname'])
            ->where('game_type', GameType::Darts)
            ->whereIn('status', [ReservationStatus::Entering, ReservationStatus::Leaving])
            ->latest('checked_in_at')
            ->limit(12)
            ->get();

        $people = $reservations->flatMap(function (Reservation $r) {
            $playing = $r->status === ReservationStatus::Entering;

            return collect([$r->user])->concat($r->companions)->map(fn (User $u) => [
                'user' => $u,
                'playing' => $playing,
                'since' => $r->checked_in_at,
            ]);
        })
            ->sortByDesc('playing')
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
                'recorded' => $mine->count(),
                'last_recorded_at' => $last,
                // 保存するときに「直前に記録があります」と確認が出る人
                'recent' => $last !== null && $minutes > 0 && $last->gte(now()->subMinutes($minutes)),
            ];
        });
    }
}
