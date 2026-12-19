<?php

namespace App\Services;

use App\Models\Reservation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 参加者の画面が数秒おきに「整理券に変化があったか」を確かめるための、目印の文字列を作る。
 *
 * 画面を表示したときの値（data-state / data-members）と、数秒おきに取りに来た値（/dashboard/status）が違えば、
 * 変化があったとわかるので、画面を読み直す（resources/js/dashboard.js）。
 * ダーツとミニゲームの整理券を同時に持てるので、関わっている整理券すべてをまとめて1つの文字列にする。
 */
class TicketWatch
{
    /**
     * 整理券の状態の目印。「整理番号:ステータス」を整理番号の順に並べたもの（例：「12:reserved,15:entering」）。
     * 整理券が増えた・終わった・呼び出された、などで変わる。整理券がなければ空文字。
     *
     * @param  Collection<int, Reservation>  $tickets
     */
    public function stateKey(Collection $tickets): string
    {
        return $tickets
            ->sortBy(fn (Reservation $r) => $r->getKey())
            ->map(fn (Reservation $r) => "{$r->id}:{$r->status->value}")
            ->implode(',');
    }

    /**
     * グループの顔ぶれ（代表者と同行者）の目印。整理券ごとに「整理番号=代表者のID:中間テーブルの行のID,…」を
     * 「;」でつないだもの。整理券がなければ空文字。
     *
     *   - 代表者の画面 … 同行者が参加した・抜けたら、一覧を新しくするために読み直す
     *   - 同行者の画面 … 代表者が先に退店して、自分が新しい代表者になったら、代表者の画面に切り替える
     *
     * 行のIDは参加するたびに新しい番号になり、使い回されない
     * （人数だけだと「1人抜けて、別の1人が入った」ときに気づけないため）。
     *
     * @param  Collection<int, Reservation>  $tickets
     */
    public function membersKey(Collection $tickets): string
    {
        if ($tickets->isEmpty()) {
            return '';
        }

        $rows = DB::table('reservation_companions')
            ->whereIn('reservation_id', $tickets->modelKeys())
            ->orderBy('id')
            ->get(['id', 'reservation_id'])
            ->groupBy('reservation_id');

        return $tickets
            ->sortBy(fn (Reservation $r) => $r->getKey())
            ->map(fn (Reservation $r) => "{$r->id}={$r->user_id}:".collect($rows->get($r->id, []))->pluck('id')->implode(','))
            ->implode(';');
    }
}
