<?php

namespace App\Http\Controllers;

use App\Enums\GameType;
use App\Exceptions\TicketException;
use App\Services\ReservationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * ログイン済みの参加者による、整理券の発行と取り消し。
 */
class ReservationController extends Controller
{
    public function store(Request $request, ReservationService $reservations): RedirectResponse
    {
        $data = $request->validate([
            'game_type' => ['required', Rule::enum(GameType::class)],
            'party_size' => ['required', 'integer', 'between:1,'.config('ticket.max_party_size')],
        ], [
            'game_type' => 'ゲームを選んでください。',
            'party_size' => '人数を選んでください。',
        ]);

        try {
            $reservations->create($request->user(), GameType::from($data['game_type']), (int) $data['party_size']);
        } catch (TicketException $e) {
            return back()->withErrors(['ticket' => $e->getMessage()]);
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
