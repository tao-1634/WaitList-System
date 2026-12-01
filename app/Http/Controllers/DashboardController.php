<?php

namespace App\Http\Controllers;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Services\MemberQr;
use App\Services\ReceptionHours;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * 参加者のマイページ（整理券・待ち組数・会員証QR・同行者用QR）。
 * 同行者として組に参加している人には、組の整理券（代表者の整理券）を出す。
 */
class DashboardController extends Controller
{
    public function show(
        Request $request,
        ReservationService $reservations,
        ReceptionHours $reception,
        MemberQr $qr,
    ): View {
        $reservations->expireOverdueCalls();

        $user = $request->user();
        // 自分が代表者として持っている整理券
        $own = $user->activeReservation()->with('companions:id,nickname')->first();
        // 同行者として参加している組の整理券（自分の整理券がないときだけ）
        $group = $own ? null : $user->activeGroup()->with('user:id,nickname')->first();
        $ticket = $own ?? $group;

        // 同行者用QRコード。代表者で、まだ同行者の枠が残っているときだけ出す
        // 入店したあと・途中退店があった組は、同行者を追加できない（ReservationService::joinBlockedReason と同じ判定）
        $canInvite = $own
            && $own->status !== ReservationStatus::Entering
            && $own->member_checked_out_at === null
            && $own->companions->count() < $own->companionLimit();

        return view('dashboard', [
            'user' => $user,
            'reservation' => $own,
            'group' => $group,
            'ticket' => $ticket,
            'waitingAhead' => $this->waitingAhead($ticket, $reservations),
            'inviteUrl' => $canInvite ? route('companions.show', $own->invite_token) : null,
            'inviteQrSvg' => $canInvite ? $qr->forText(route('companions.show', $own->invite_token)) : null,
            // 整理券に関わっていないときに、直前の結果（退店・キャンセル・不在）を見せる
            'last' => $ticket ? null : $user->reservations()->latest('id')->first(),
            'qrSvg' => $qr->svg($user),
            'membersKey' => $this->membersKey($ticket),
            'isOpen' => $reception->isOpen(),
            'receptionLabels' => $reception->labels(),
        ]);
    }

    /**
     * 画面が数秒おきに取りに来る、最新の状態（JSON）。
     */
    public function status(Request $request, ReservationService $reservations): JsonResponse
    {
        $reservations->expireOverdueCalls();

        $user = $request->user();
        $own = $user->activeReservation()->first();
        // 同行者は、組の整理券の状態を見る（呼び出されたら、同行者のスマホにも出る）
        $ticket = $own ?? $user->activeGroup()->first();

        return response()->json([
            'status' => $ticket?->status->value,
            'waiting_ahead' => $this->waitingAhead($ticket, $reservations),
            // グループの顔ぶれが変わったことに気づくため（membersKey の説明を参照）
            'members' => $this->membersKey($ticket),
        ]);
    }

    /**
     * グループの顔ぶれ（代表者と同行者）を表す文字列。整理券に関わっていなければ空文字。
     * 画面を表示したときの値と、数秒おきに取りに来た値が違えば、顔ぶれが変わったとわかる。
     *
     *   - 代表者の画面 … 同行者が参加した・抜けたら、一覧を新しくするために読み直す
     *   - 同行者の画面 … 代表者が先に退店して、自分が新しい代表者になったら、代表者の画面に切り替える
     *
     * 「代表者のID:中間テーブルの行のID,…」の形。行のIDは参加するたびに新しい番号になり、使い回されない
     * （人数だけだと「1人抜けて、別の1人が入った」ときに気づけないため）。
     */
    private function membersKey(?Reservation $ticket): string
    {
        if (! $ticket) {
            return '';
        }

        $companions = DB::table('reservation_companions')
            ->where('reservation_id', $ticket->id)
            ->orderBy('id')
            ->pluck('id')
            ->implode(',');

        return "{$ticket->user_id}:{$companions}";
    }

    private function waitingAhead(?Reservation $reservation, ReservationService $reservations): ?int
    {
        if ($reservation?->status !== ReservationStatus::Reserved) {
            return null;
        }

        return $reservations->waitingAhead($reservation);
    }
}
