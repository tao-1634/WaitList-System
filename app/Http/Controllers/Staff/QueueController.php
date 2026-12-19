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
use Illuminate\Http\Request;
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
            $entered = $this->reservations->enter($reservation);
            $fee = $entered->entry_fee !== null ? "お客様から料金 {$entered->entry_fee}円（{$entered->party_size}名分）を集金してください。" : '';
            $table = $entered->tableLabel() !== null ? "{$entered->tableLabel()}にご案内してください。" : '';

            return "{$entered->id}番を入店にしました。{$table}{$fee}";
        });
    }

    /**
     * 延長（1ゲームだけ。追加料金あり）。
     */
    public function extend(Reservation $reservation): RedirectResponse
    {
        return $this->run(function () use ($reservation) {
            $extended = $this->reservations->extend($reservation);

            return "{$extended->id}番を1ゲーム延長しました。お客様から追加料金 {$extended->extension_fee}円（{$extended->party_size}名）を集金してください。";
        });
    }

    /**
     * プレイ中の組の台を付け替える（自動で決まった台とちがう台に案内したとき）。
     * ほかの組がいる台を選んだら、2組の台を入れ替える。
     */
    public function moveTable(Request $request, Reservation $reservation): RedirectResponse
    {
        // 数字でない値は 0 にして、サービス側の「1〜台数から選んでください」で止める
        $tableNo = filter_var($request->input('table_no'), FILTER_VALIDATE_INT) ?: 0;

        return $this->run(function () use ($reservation, $tableNo) {
            [$moved, $swapped] = $this->reservations->moveTable($reservation, $tableNo);

            if ($swapped !== null) {
                $swappedTo = $swapped->tableLabel() ?? '台が未設定';

                return "{$moved->id}番を{$moved->tableLabel()}にしました。{$moved->tableLabel()}にいた{$swapped->id}番は{$swappedTo}になりました。";
            }

            return "{$moved->id}番を{$moved->tableLabel()}にしました。";
        });
    }

    public function checkOut(Reservation $reservation): RedirectResponse
    {
        return $this->run(function () use ($reservation) {
            $this->reservations->checkOut($reservation);

            return "{$reservation->id}番を退店にしました。";
        });
    }

    /**
     * 呼び出しの保留（ほかのゲームを続けたいお客様など）。順番待ちの最優先に戻す。
     */
    public function hold(Reservation $reservation): RedirectResponse
    {
        return $this->run(function () use ($reservation) {
            $this->reservations->hold($reservation);

            return "{$reservation->id}番を保留にしました。順番待ちの最優先になり、次に呼び出すときに最初に呼ばれます。";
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
     * 組の人数を1人減らす（券の人数より少なく来たとき）。入店済みなら、入店料金も計算し直す。
     */
    public function reduceParty(Reservation $reservation): RedirectResponse
    {
        return $this->run(function () use ($reservation) {
            $after = $this->reservations->reduceParty($reservation);
            $fee = $after->entry_fee !== null ? "料金は {$after->entry_fee}円（{$after->party_size}名分）です。" : '';

            return "{$after->id}番の人数を{$after->party_size}名にしました。{$fee}";
        });
    }

    /**
     * 組の1人だけを退店にする（来ていない人・先に帰った人がいるとき）。
     * 代表者のときは、いちばん先に参加した同行者が新しい代表者になる。
     */
    public function checkOutMember(Reservation $reservation, User $member): RedirectResponse
    {
        return $this->run(function () use ($reservation, $member) {
            $after = $this->reservations->checkOutMember($reservation, $member);

            // $reservation は操作の前の状態（URLから読んだもの）。代表者だったかは、こちらで見る
            if ($reservation->user_id === $member->getKey()) {
                return "{$reservation->id}番の代表 {$member->nickname}様を退店にしました。新しい代表は {$after->user->nickname}様です。";
            }

            return "{$reservation->id}番の {$member->nickname}様を退店にしました（グループから外しました）。";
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
