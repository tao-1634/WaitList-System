<?php

namespace App\Http\Controllers;

use App\Services\RankingService;
use App\Services\ReservationService;
use App\Services\TicketWatch;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 参加者むけの、ダーツのランキングのページ。
 */
class RankingController extends Controller
{
    /** ランキングに出す人数 */
    private const LIMIT = 10;

    public function show(Request $request, RankingService $ranking, ReservationService $reservations, TicketWatch $watch): View
    {
        $reservations->expireOverdueCalls();

        $user = $request->user();
        $tickets = $user->currentTickets();

        return view('ranking', [
            'user' => $user,
            'ranking' => $ranking->top(self::LIMIT),
            // 自分の順位と自己ベスト（まだ記録がなければ null）
            'myEntry' => $ranking->entryOf($user),
            // ランキングを見ているあいだに呼ばれても気づけるように、整理券の状態も渡す
            // （同行者は、組の整理券。呼び出し中のものが先頭に来る）
            'reservation' => $tickets->first(),
            'stateKey' => $watch->stateKey($tickets),
        ]);
    }
}
