<?php

namespace App\Http\Controllers;

use App\Enums\GameType;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Services\MemberQr;
use App\Services\RankingService;
use App\Services\ReceptionHours;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 参加者のマイページ（ダーツのランキング・自分の整理券・待ち組数・会員証QR）。
 */
class DashboardController extends Controller
{
    /** ランキングに出す人数 */
    private const RANKING_LIMIT = 10;

    public function show(
        Request $request,
        ReservationService $reservations,
        ReceptionHours $reception,
        RankingService $ranking,
        MemberQr $qr,
    ): View {
        $reservations->expireOverdueCalls();

        $user = $request->user();
        $active = $user->activeReservation()->first();

        return view('dashboard', [
            'user' => $user,
            'reservation' => $active,
            'waitingAhead' => $this->waitingAhead($active, $reservations),
            // 整理券を持っていないときに、直前の結果（退店・キャンセル・不在）を見せる
            'last' => $active ? null : $user->reservations()->latest('id')->first(),
            'qrSvg' => $qr->svg($user),
            'games' => GameType::cases(),
            'maxPartySize' => (int) config('ticket.max_party_size'),
            'isOpen' => $reception->isOpen(),
            'receptionLabels' => $reception->labels(),
            'ranking' => $ranking->top(self::RANKING_LIMIT),
            // 自分の順位と自己ベスト（まだ記録がなければ null）
            'myEntry' => $ranking->entryOf($user),
        ]);
    }

    /**
     * 画面が数秒おきに取りに来る、最新の状態（JSON）。
     */
    public function status(Request $request, ReservationService $reservations): JsonResponse
    {
        $reservations->expireOverdueCalls();

        $active = $request->user()->activeReservation()->first();

        return response()->json([
            'status' => $active?->status->value,
            'waiting_ahead' => $this->waitingAhead($active, $reservations),
        ]);
    }

    private function waitingAhead(?Reservation $reservation, ReservationService $reservations): ?int
    {
        if ($reservation?->status !== ReservationStatus::Reserved) {
            return null;
        }

        return $reservations->waitingAhead($reservation);
    }
}
