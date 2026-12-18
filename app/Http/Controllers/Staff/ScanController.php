<?php

namespace App\Http\Controllers\Staff;

use App\Enums\ReservationStatus;
use App\Exceptions\TicketException;
use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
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
     * スキャンのためだけの画面。カメラの映像を画面いっぱいに出し、開いたらすぐカメラを起動する。
     * 照合の処理（store）と結果のポップアップは、ふつうの入店照合の画面と同じ。
     */
    public function full(): View
    {
        return view('staff.scan-full');
    }

    /**
     * 読み取った文字列（会員証QR、または手入力の整理番号）を照合する。
     * 画面を切り替えずに結果を出したいので、JSONで返す。
     * result は、entered（入店した）か waiting（満台なので、到着だけ記録した）。
     */
    public function store(Request $request, ReservationService $reservations): JsonResponse
    {
        // 入力チェック。止まったときも、ほかのエラーと同じ形（ok・message）の日本語で返す
        // （$request->validate() に任せると、Laravelの英語のメッセージが、別の形で返ってしまう）。
        // 会員証QRは40文字なので、100文字を超えるもの（ほかのサイトのURLなど）は、この店のQRではない。
        $validator = Validator::make($request->all(), ['code' => ['required', 'string', 'max:100']], [
            'code.required' => 'QRコードを読み取るか、整理番号を入力してください。',
            'code' => '無効なQRコードです。',
        ]);

        if ($validator->fails()) {
            return response()->json(['ok' => false, 'message' => $validator->errors()->first()], 422);
        }

        $data = $validator->validated();

        try {
            $reservation = $reservations->checkIn($data['code']);
        } catch (TicketException $e) {
            // 読み取った人がいまプレイ中なら、その場で「退店にする」を押せるようにする（店舗画面を開かなくて済む）。
            // 「すでに入店しています」のほか、ほかのゲームに入店しようとして止まったとき（先に退店が要る）もここに来る。
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
                'checkout' => $this->checkoutOffer($reservations->playingFor($data['code'])),
            ], 422);
        }

        $nickname = $reservation->user->nickname;
        $summary = "{$reservation->id}番・{$reservation->game_type->label()}・{$reservation->party_size}名";

        // 同行者の会員証QRで照合したときは、だれのQRだったかも出す（スタッフが組を取り違えないように）
        $scanned = User::query()->where('qr_token', trim($data['code']))->first();
        if ($scanned !== null && $scanned->isNot($reservation->user)) {
            $nickname .= '様の組';
            $summary .= "（同行者 {$scanned->nickname}様のQRで照合）";
        } else {
            $nickname .= '様';
        }

        // 満台だったとき。到着を記録して、台が空くまで待ってもらう（30分の期限は止まる）。
        if ($reservation->status === ReservationStatus::Arrived) {
            return response()->json([
                'ok' => true,
                'result' => 'waiting',
                'message' => "{$nickname} 満台のためお待ちください",
                'detail' => "{$summary}。到着を記録しました。台が空いたら、もう一度読み取るか、店舗画面の「入店させる」を押してください。",
            ]);
        }

        // 料金のあるゲームは、金額（組の合計）も出す。照合の画面はお客様も見るので、お客様に向けた言い方にする
        if ($reservation->entry_fee !== null) {
            $summary .= "。料金 {$reservation->entry_fee}円（{$reservation->party_size}名分）をお支払いください";
        }

        // 案内する台（例：「台2へどうぞ」）。大きく出る1行目に入れる。台が1つしかないゲームは迷わないので出さない
        $table = $reservation->tableLabel() !== null && $reservation->game_type->tables() > 1
            ? "　{$reservation->tableLabel()}へどうぞ"
            : '';

        return response()->json([
            'ok' => true,
            'result' => 'entered',
            'message' => "{$nickname} いらっしゃいませ{$table}",
            'detail' => $summary,
            'table' => $reservation->table_no,
        ]);
    }

    /**
     * 照合の画面から、プレイ中の組を退店にする（会員証QRを読んで「退店にする」を押したとき）。
     * 店舗画面の「退店」と同じ処理（組の全員が退店になる）。
     */
    public function checkOut(Reservation $reservation, ReservationService $reservations): JsonResponse
    {
        try {
            $reservations->checkOut($reservation);
        } catch (TicketException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        $table = $reservation->tableLabel() !== null && $reservation->game_type->tables() > 1
            ? "{$reservation->tableLabel()}が空きました。"
            : '';

        return response()->json([
            'ok' => true,
            'result' => 'checked_out',
            'message' => "{$reservation->id}番 退店しました",
            'detail' => "{$reservation->game_type->label()}・{$reservation->party_size}名（組の全員）。{$table}店舗画面で次のお客様を呼び出せます。",
        ]);
    }

    /**
     * 照合できなかった人がプレイ中のとき、ポップアップに出す「退店にする」ボタンの中身。プレイ中でなければ null。
     *
     * @return array{id: int, url: string, label: string}|null
     */
    private function checkoutOffer(?Reservation $playing): ?array
    {
        if ($playing === null) {
            return null;
        }

        $table = $playing->tableLabel() !== null && $playing->game_type->tables() > 1 ? "・{$playing->tableLabel()}" : '';

        return [
            'id' => $playing->id,
            'url' => route('staff.scan.checkout', $playing),
            'label' => "{$playing->id}番（{$playing->game_type->label()}{$table}・{$playing->party_size}名）をプレイ中です",
        ];
    }
}
