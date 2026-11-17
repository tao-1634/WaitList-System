<?php

namespace App\Http\Controllers\Staff;

use App\Enums\ReservationStatus;
use App\Exceptions\TicketException;
use App\Http\Controllers\Controller;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 入店照合（会員証QRの読み取り）。
 */
class ScanController extends Controller
{
    public function show(): View
    {
        return view('staff.scan');
    }

    /**
     * 読み取った文字列（会員証QR、または手入力の整理番号）を照合する。
     * 画面を切り替えずに結果を出したいので、JSONで返す。
     * result は、entered（入店した）か waiting（満台なので、到着だけ記録した）。
     */
    public function store(Request $request, ReservationService $reservations): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:100']]);

        try {
            $reservation = $reservations->checkIn($data['code']);
        } catch (TicketException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        $nickname = $reservation->user->nickname;
        $summary = "{$reservation->id}番・{$reservation->game_type->label()}・{$reservation->party_size}名";

        // 満台だったとき。到着を記録して、台が空くまで待ってもらう（30分の期限は止まる）。
        if ($reservation->status === ReservationStatus::Arrived) {
            return response()->json([
                'ok' => true,
                'result' => 'waiting',
                'message' => "{$nickname}様 満台のためお待ちください",
                'detail' => "{$summary}。到着を記録しました。台が空いたら、もう一度読み取るか、店舗画面の「入店させる」を押してください。",
            ]);
        }

        return response()->json([
            'ok' => true,
            'result' => 'entered',
            'message' => "{$nickname}様 いらっしゃいませ",
            'detail' => $summary,
        ]);
    }
}
