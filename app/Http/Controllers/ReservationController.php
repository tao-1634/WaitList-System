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
    public function create(Request $request, ReceptionHours $reception): View|RedirectResponse
    {
        // すでに整理券を持っている人は、マイページで自分の整理券を見てもらう
        if ($request->user()->activeReservation()->exists()) {
            return redirect()->route('dashboard')->withErrors(['ticket' => 'すでに整理券をお持ちです。']);
        }

        // 同行者として組に参加している人は、代表者の整理券で入店する
        if ($request->user()->activeGroup()->exists()) {
            return redirect()->route('dashboard')->withErrors(['ticket' => ReservationService::COMPANION_CANNOT_TAKE]);
        }

        return view('reservations.create', [
            'games' => GameType::enabled(),
            'maxPartySize' => (int) config('ticket.max_party_size'),
            'isOpen' => $reception->isOpen(),
            'receptionLabels' => $reception->labels(),
        ]);
    }

    public function store(Request $request, ReservationService $reservations): RedirectResponse
    {
        $data = $request->validate([
            'game_type' => ['required', Rule::enum(GameType::class)->only(GameType::enabled())],
            'party_size' => ['required', 'integer', 'between:1,'.config('ticket.max_party_size')],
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
        try {
            // 「どの予約を消すか」をリクエストから受け取らず、ログイン中の本人の予約だけを対象にする。
            // 他人の整理番号を送りつけて取り消す、という攻撃ができない作りにしている。
            $reservations->cancel($request->user());
        } catch (TicketException $e) {
            return back()->withErrors(['ticket' => $e->getMessage()]);
        }

        return redirect()->route('dashboard')->with('status', '整理券を取り消しました。');
    }
}
