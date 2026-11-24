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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ダーツのスコア入力（スタッフ専用）。
 */
class ScoreController extends Controller
{
    public function index(Request $request): View
    {
        // 入力エラーで戻ってきたときに、選んでいた人をそのまま表示する。
        // 送られてきた値は数字とは限らない（player_id[]=1 のように配列を送りつけることもできる）。
        // 配列のまま find() に渡すと「複数件の検索」になって画面が500エラーになるので、数字のときだけ使う。
        $selectedId = $request->old('player_id');

        return view('staff.scores.index', [
            'games' => DartsGame::cases(),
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
        $data = $this->validateScore($request);
        $player = $this->findPlayer($request);

        $score = new DartScore($data);
        $score->user()->associate($player);
        $score->recorder()->associate($request->user());
        $score->save();

        $rank = $ranking->entryOf($player)['rank'];

        return redirect()->route('staff.scores.index')->with(
            'status',
            sprintf('%s様の記録を保存しました（%s・PPD %.2f・現在%d位）。', $player->nickname, $score->game->label(), $score->ppd, $rank),
        );
    }

    public function edit(DartScore $score): View
    {
        return view('staff.scores.edit', [
            'score' => $score->load('user:id,nickname'),
            'games' => DartsGame::cases(),
        ]);
    }

    public function update(Request $request, DartScore $score): RedirectResponse
    {
        // プレイした人は変えられない（まちがえたときは、消して入れ直す）
        $score->update($this->validateScore($request));

        return redirect()->route('staff.scores.index')->with('status', "記録（No.{$score->id}）を修正しました。");
    }

    public function destroy(DartScore $score): RedirectResponse
    {
        $score->delete();

        return redirect()->route('staff.scores.index')->with('status', "記録（No.{$score->id}）を削除しました。");
    }

    /**
     * スコアの入力チェック。
     *
     * @return array{game: int, darts_thrown: int, remaining_points: int}
     */
    private function validateScore(Request $request): array
    {
        $data = $request->validate([
            'game' => ['required', 'integer', Rule::in(array_column(DartsGame::cases(), 'value'))],
            'darts_thrown' => ['required', 'integer', 'between:1,999'],
            'remaining_points' => ['required', 'integer', 'min:0'],
        ], [
            'game' => 'ゲーム（301 / 501）を選んでください。',
            'darts_thrown' => '投げた本数は、1〜999の数字で入力してください。',
            'remaining_points' => '残りの点数は、0以上の数字で入力してください。',
        ]);

        $game = DartsGame::from((int) $data['game']);
        $darts = (int) $data['darts_thrown'];
        $remaining = (int) $data['remaining_points'];

        if ($remaining > $game->startPoints()) {
            throw ValidationException::withMessages([
                'remaining_points' => "残りの点数は、{$game->label()}以下で入力してください。",
            ]);
        }

        // ありえない数字（入力ミス）をはじく。1投で取れるのは最大60点。
        $scored = DartScore::pointsScored($game, $remaining);
        if ($scored > $darts * DartScore::MAX_POINTS_PER_DART) {
            throw ValidationException::withMessages([
                'darts_thrown' => "{$darts}本で{$scored}点は取れません（1投の最大は".DartScore::MAX_POINTS_PER_DART.'点）。本数と残りの点数を確認してください。',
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
     * @return Collection<int, array{id: int, nickname: string, playing: bool}>
     */
    private function candidates(): Collection
    {
        return Reservation::query()
            ->with(['user:id,nickname', 'companions:id,nickname'])
            ->where('game_type', GameType::Darts)
            ->whereIn('status', [ReservationStatus::Entering, ReservationStatus::Leaving])
            ->latest('checked_in_at')
            ->limit(12)
            ->get()
            ->flatMap(function (Reservation $r) {
                $playing = $r->status === ReservationStatus::Entering;

                return collect([$r->user])->concat($r->companions)->map(fn (User $u) => [
                    'id' => $u->id,
                    'nickname' => $u->nickname,
                    'playing' => $playing,
                ]);
            })
            ->sortByDesc('playing')
            ->unique('id')
            ->values();
    }
}
