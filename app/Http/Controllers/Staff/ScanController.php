<?php

namespace App\Http\Controllers\Staff;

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
     */
    public function store(Request $request, ReservationService $reservations): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:100']]);

        try {
            $reservation = $reservations->checkIn($data['code']);
        } catch (TicketException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'message' => "{$reservation->user->nickname}様 いらっしゃいませ",
            'detail' => "{$reservation->id}番・{$reservation->game_type->label()}・{$reservation->party_size}名",
        ]);
    }
}
