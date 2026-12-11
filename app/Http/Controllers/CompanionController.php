<?php

namespace App\Http\Controllers;

use App\Enums\GameType;
use App\Exceptions\TicketException;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 同行者（代表者といっしょに来た人）の参加・抜ける・外す。
 *
 * 流れ:
 *   1. 代表者が整理券を受け取ると、マイページに「同行者用QRコード」が出る
 *   2. 同行者がスマホのカメラで読むと、/join/{ランダムな文字列} が開く（未ログインなら、ログイン・アカウント作成のあとで戻ってくる）
 *   3. 確認画面で「同行者として参加する」を押すと、参加になる（GETでは何も変えない）
 */
class CompanionController extends Controller
{
    /**
     * 参加の確認画面。参加できないときは、その理由を出す。
     */
    public function show(Request $request, string $token, ReservationService $reservations): View
    {
        $reservations->expireOverdueCalls();

        $reservation = $this->findByToken($token);

        return view('companions.join', [
            'token' => $token,
            'reservation' => $reservation,
            'blockedReason' => $reservation
                ? $reservations->joinBlockedReason($request->user(), $reservation)
                : 'この同行者用QRコードは無効です。',
        ]);
    }

    public function store(Request $request, string $token, ReservationService $reservations): RedirectResponse
    {
        $reservation = $this->findByToken($token);

        if ($reservation === null) {
            return redirect()->route('companions.show', $token);
        }

        try {
            $reservations->join($request->user(), $reservation);
        } catch (TicketException $e) {
            return redirect()->route('companions.show', $token)->withErrors(['ticket' => $e->getMessage()]);
        }

        return redirect()->route('dashboard')->with('status', "{$reservation->user->nickname}様の組に、同行者として参加しました。");
    }

    /**
     * 同行者が、自分で組から抜ける。
     */
    public function leave(Request $request, ReservationService $reservations): RedirectResponse
    {
        // どのゲームの組から抜けるか（同行者として参加できるのは、ゲームごとに1組まで）
        $game = GameType::tryFrom((string) $request->input('game_type'));
        if ($game === null) {
            return redirect()->route('dashboard')->withErrors(['ticket' => '同行者として参加している組はありません。']);
        }

        try {
            $reservations->leave($request->user(), $game);
        } catch (TicketException $e) {
            return redirect()->route('dashboard')->withErrors(['ticket' => $e->getMessage()]);
        }

        return redirect()->route('dashboard')->with('status', '組から抜けました。');
    }

    /**
     * 代表者が、同行者を組から外す。
     * 外せるのは「ログイン中の本人が代表者の整理券」の同行者だけ（他人の組はいじれない）。
     */
    public function remove(Request $request, User $companion, ReservationService $reservations): RedirectResponse
    {
        try {
            $reservations->removeCompanion($request->user(), $companion);
        } catch (TicketException $e) {
            return redirect()->route('dashboard')->withErrors(['ticket' => $e->getMessage()]);
        }

        return redirect()->route('dashboard')->with('status', "{$companion->nickname}様を、同行者から外しました。同行者用QRコードは新しいものに変わりました。");
    }

    private function findByToken(string $token): ?Reservation
    {
        // 会員証QRと同じく40文字のランダムな文字列。形が違うものは、DBに問い合わせるまでもなく無効
        if (preg_match('/\A[A-Za-z0-9]{40}\z/', $token) !== 1) {
            return null;
        }

        return Reservation::query()->with('user:id,nickname')->where('invite_token', $token)->first();
    }
}
