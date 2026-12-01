<?php

namespace App\Http\Controllers\Staff;

use App\Enums\GameType;
use App\Exceptions\TicketException;
use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * 店舗画面（待機列・呼び出し・入店・退店）。
 */
class QueueController extends Controller
{
    public function __construct(private readonly ReservationService $reservations) {}

    public function index(): View
    {
        return view('staff.index', ['board' => $this->reservations->board()]);
    }

    /**
     * 待機列の部分だけのHTML。画面が数秒おきに取りに来て、差し替える。
     */
    public function board(): View
    {
        return view('staff._board', ['board' => $this->reservations->board()]);
    }

    public function call(GameType $game): RedirectResponse
    {
        return $this->run(function () use ($game) {
            $reservation = $this->reservations->callNext($game);

            return "{$game->label()}：{$reservation->id}番のお客様を呼び出しました。";
        });
    }

    /**
     * 到着済み（台待ち）のお客様を入店させる。
     */
    public function enter(Reservation $reservation): RedirectResponse
    {
        return $this->run(function () use ($reservation) {
            $this->reservations->enter($reservation);

            return "{$reservation->id}番を入店にしました。";
        });
    }

    public function checkOut(Reservation $reservation): RedirectResponse
    {
        return $this->run(function () use ($reservation) {
            $this->reservations->checkOut($reservation);

            return "{$reservation->id}番を退店にしました。";
        });
    }

    public function absent(Reservation $reservation): RedirectResponse
    {
        return $this->run(function () use ($reservation) {
            $this->reservations->markAbsent($reservation);

            return "{$reservation->id}番を不在にしました。";
        });
    }

    /**
     * 同行者を1人だけ退店にする（＝組から外す）。来ていない人・先に帰った人がいるとき。
     */
    public function removeCompanion(Reservation $reservation, User $companion): RedirectResponse
    {
        return $this->run(function () use ($reservation, $companion) {
            $this->reservations->removeCompanionByStaff($reservation, $companion);

            return "{$reservation->id}番の同行者 {$companion->nickname}様を退店にしました（組から外しました）。";
        });
    }

    /**
     * 操作を実行して店舗画面に戻る。ルール違反のときは、そのメッセージを出す。
     *
     * @param  Closure(): string  $action  成功時のメッセージを返す
     */
    private function run(Closure $action): RedirectResponse
    {
        try {
            return redirect()->route('staff.index')->with('status', $action());
        } catch (TicketException $e) {
            return redirect()->route('staff.index')->withErrors(['ticket' => $e->getMessage()]);
        }
    }
}
