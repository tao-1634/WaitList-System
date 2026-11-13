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
    public function index(): View
    {
        return view('staff.scores.index', [
            'games' => DartsGame::cases(),
            'candidates' => $this->candidates(),
            // 入力欄の候補に出すニックネーム（参加者だけ）
            'nicknames' => User::query()->where('role', UserRole::Guest)->orderBy('nickname')->pluck('nickname'),
            'scores' => DartScore::query()->with(['user:id,nickname', 'recorder:id,nickname'])->latest('id')->paginate(30),
        ]);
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
     * 入力された文字列から、プレイした人を探す。
     * ニックネームでも、会員証QRの中身（QRリーダーで読んだ文字列）でもよい。
     */
    private function findPlayer(Request $request): User
    {
        $input = trim((string) $request->validate(
            ['player' => ['required', 'string', 'max:100']],
            ['player' => 'ニックネームを入力するか、会員証QRを読み取ってください。'],
        )['player']);

        $player = User::query()
            ->where('role', UserRole::Guest)
            ->where(fn ($query) => $query->where('qr_token', $input)->orWhere('nickname', $input))
            ->first();

        if ($player === null) {
            throw ValidationException::withMessages([
                'player' => "「{$input}」というニックネームのアカウントが見つかりません。",
            ]);
        }

        return $player;
    }

    /**
     * 入力しやすいように、「いまダーツをプレイ中」「最近ダーツを終えた」人を候補として出す。
     *
     * @return Collection<int, string>
     */
    private function candidates(): Collection
    {
        return Reservation::query()
            ->with('user:id,nickname')
            ->where('game_type', GameType::Darts)
            ->whereIn('status', [ReservationStatus::Entering, ReservationStatus::Leaving])
            ->latest('checked_in_at')
            ->limit(12)
            ->get()
            ->map(fn (Reservation $r) => $r->user->nickname)
            ->unique()
            ->values();
    }
}
