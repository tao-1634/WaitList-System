<?php

namespace App\Http\Controllers;

use App\Enums\GameType;
use App\Exceptions\TicketException;
use App\Services\ReceptionHours;
use App\Services\ReservationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ログイン済みの参加者による、整理券の発行と取り消し。
 */
class ReservationController extends Controller
{
    /**
     * 整理券を受け取る画面（ゲームと人数を選ぶ）。
     *
     * マイページには「整理券を受け取る」ボタンだけを置き、押すとこの画面に来る。
     * 2段階にして、まちがえて押してもすぐには発行されず、「戻る」で引き返せるようにしている。
     */
    public function create(Request $request, ReceptionHours $reception, ReservationService $reservations): View|RedirectResponse
    {
        // 整理券は枠（ダーツ／ミニゲーム）ごとに1枚まで。代表者・同行者として関わっている枠のゲームは選べない
        // （同行者として組に参加している人は、そのゲームは代表者の整理券で入店する）
        $user = $request->user();
        $games = GameType::availableFor($user->currentTickets()->map(fn ($r) => $r->game_type)->all());

        // どのゲームも受け取れない人は、マイページで自分の整理券を見てもらう
        if ($games === []) {
            $message = $user->activeReservations()->exists() ? 'すでに整理券をお持ちです。' : ReservationService::COMPANION_CANNOT_TAKE;

            return redirect()->route('dashboard')->withErrors(['ticket' => $message]);
        }

        return view('reservations.create', [
            'games' => $games,
            'maxPartySize' => max(array_map(fn (GameType $game) => $game->maxPartySize(), $games)),
            'isOpen' => $reception->isOpen(),
            'receptionLabels' => $reception->labels(),
            // ゲームごとの、いまの待ち組数・人数（選ぶ前に混み具合がわかるように）
            'waitingCounts' => $reservations->waitingCounts($games),
        ]);
    }

    public function store(Request $request, ReservationService $reservations): RedirectResponse
    {
        $data = $request->validate([
            'game_type' => ['required', Rule::enum(GameType::class)->only(GameType::enabled())],
            // ゲームごとの上限（テーブルサッカーは2人まで、など）は、ReservationService::create() で確かめる
            'party_size' => ['required', 'integer', 'min:1'],
        ], [
            'game_type' => 'ゲームを選んでください。',
            'party_size' => '人数を選んでください。',
        ]);

        try {
            $reservations->create($request->user(), GameType::from($data['game_type']), (int) $data['party_size']);
        } catch (TicketException $e) {
            // 受付時間外になった、など。選んだ内容を残したまま、整理券を受け取る画面に戻す
            return redirect()->route('reservations.create')->withErrors(['ticket' => $e->getMessage()])->withInput();
        }

        return redirect()->route('dashboard')->with('status', '整理券を発行しました。');
    }

    public function cancel(Request $request, ReservationService $reservations): RedirectResponse
    {
        // どのゲームの整理券を取り消すか。整理番号は受け取らず、ログイン中の本人の、そのゲームの予約だけを対象にする。
        // 他人の整理番号を送りつけて取り消す、という攻撃ができない作りにしている。
        $game = GameType::tryFrom((string) $request->input('game_type'));
        if ($game === null) {
            return back()->withErrors(['ticket' => '取り消せる整理券がありません。']);
        }

        try {
            $reservations->cancel($request->user(), $game);
        } catch (TicketException $e) {
            return back()->withErrors(['ticket' => $e->getMessage()]);
        }

        return redirect()->route('dashboard')->with('status', "{$game->label()}の整理券を取り消しました。");
    }
}
