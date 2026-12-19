<?php

namespace App\Http\Controllers;

use App\Enums\GameType;
use App\Enums\ReservationStatus;
use App\Models\DartScore;
use App\Models\Reservation;
use App\Services\MemberQr;
use App\Services\RankingPrize;
use App\Services\RankingService;
use App\Services\ReceptionHours;
use App\Services\ReservationService;
use App\Services\TicketWatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 参加者のマイページ（整理券・待ち組数・会員証QR・同行者用QR）。
 *
 * 整理券は、ゲームごとに1枚ずつ同時に持てる（ダーツを待つあいだにミニゲーム、など）。
 * 持っている整理券を、呼び出し中のものを先にして、1枚ずつカードで並べる。
 * 同行者として組に参加している整理券には、組の整理券（代表者の整理券）を出す。
 */
class DashboardController extends Controller
{
    public function show(
        Request $request,
        ReservationService $reservations,
        ReceptionHours $reception,
        MemberQr $qr,
        TicketWatch $watch,
        RankingService $ranking,
        RankingPrize $prize,
    ): View {
        $reservations->expireOverdueCalls();

        $user = $request->user();
        $tickets = $user->currentTickets()->load(['user:id,nickname', 'companions:id,nickname']);

        $entries = $tickets->map(function (Reservation $ticket) use ($user, $reservations, $qr) {
            $own = $ticket->user_id === $user->getKey();

            // 同行者用QRコード。代表者で、まだ同行者の枠が残っているときだけ出す
            // 入店したあと・途中退店があった組は、同行者を追加できない（ReservationService::joinBlockedReason と同じ判定）
            $canInvite = $own
                && $ticket->status !== ReservationStatus::Entering
                && $ticket->member_checked_out_at === null
                && $ticket->companions->count() < $ticket->companionLimit();
            $inviteUrl = $canInvite ? route('companions.show', $ticket->invite_token) : null;

            return [
                'ticket' => $ticket,
                // 代表者として持っている整理券なら true。同行者として参加している組の整理券なら false
                'own' => $own,
                'waitingAhead' => $this->waitingAhead($ticket, $reservations),
                'inviteUrl' => $inviteUrl,
                'inviteQrSvg' => $inviteUrl ? $qr->forText($inviteUrl) : null,
            ];
        });

        // まだ整理券を受け取れるゲーム（関わっている整理券がない枠のゲーム）
        $availableGames = GameType::availableFor($tickets->map(fn (Reservation $r) => $r->game_type)->all());

        // ダーツの自分の順位（まだ記録がなければ null）
        $standing = $ranking->standingOf($user);

        return view('dashboard', [
            'user' => $user,
            'entries' => $entries,
            'availableGames' => $availableGames,
            // まだ受け取れるゲームの、いまの待ち組数・人数（整理券を受け取る前に混み具合がわかるように）
            'waitingCounts' => $reservations->waitingCounts($availableGames),
            // 整理券に関わっていないときに、直前の結果（退店・キャンセル・不在）を見せる
            'last' => $tickets->isEmpty() ? $user->reservations()->latest('id')->first() : null,
            'qrSvg' => $qr->svg($user),
            'stateKey' => $watch->stateKey($tickets),
            'membersKey' => $watch->membersKey($tickets),
            'isOpen' => $reception->isOpen(),
            'receptionLabels' => $reception->labels(),
            'standing' => $standing,
            // ランキングの景品の案内（締め切り・受け取り時間、自分が景品の対象か）。景品なしの設定なら null
            'prize' => $prize->notice($standing['entry']['rank'] ?? null),
            // ダーツを出店しているときは、記録がなくても「順位」のカードを出す（記録のしかたを案内する）
            'showRanking' => in_array(GameType::Darts, GameType::enabled(), true),
            // ダーツの記録を、プレイした順（1回目、2回目…）に。スタッフが記録を消したときは、残っている記録で数え直す
            'myScores' => DartScore::query()->whereBelongsTo($user)->orderBy('id')->get(),
        ]);
    }

    /**
     * 画面が数秒おきに取りに来る、最新の状態（JSON）。
     *
     *   state   … 整理券の状態の目印。変わったら画面を読み直す（TicketWatch::stateKey）
     *   members … グループの顔ぶれの目印。変わったら画面を読み直す（TicketWatch::membersKey）
     *   tickets … 整理券ごとの状態と、自分より前の待ち組数（順番待ちのときだけ。それ以外は null）
     */
    public function status(Request $request, ReservationService $reservations, TicketWatch $watch): JsonResponse
    {
        $reservations->expireOverdueCalls();

        // 同行者は、組の整理券の状態を見る（呼び出されたら、同行者のスマホにも出る）
        $tickets = $request->user()->currentTickets();

        return response()->json([
            'state' => $watch->stateKey($tickets),
            'members' => $watch->membersKey($tickets),
            'tickets' => $tickets->map(fn (Reservation $ticket) => [
                'id' => $ticket->id,
                'game' => $ticket->game_type->value,
                'status' => $ticket->status->value,
                'waiting_ahead' => $this->waitingAhead($ticket, $reservations),
            ])->values(),
        ]);
    }

    private function waitingAhead(Reservation $reservation, ReservationService $reservations): ?int
    {
        if ($reservation->status !== ReservationStatus::Reserved) {
            return null;
        }

        return $reservations->waitingAhead($reservation);
    }
}
