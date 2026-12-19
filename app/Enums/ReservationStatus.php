<?php

namespace App\Enums;

/**
 * 予約のステータス（外部設計書 4.1 の6種類 ＋ arrived）。
 *
 *   reserved → calling → entering → leaving
 *      │          │  └→ arrived → entering（来店したが満台だったとき。台が空くのを待つ）
 *      │          └──→ absence（来店がないまま30分経過 or 店舗が不在にする）
 *      └──→ cancel（本人が取り消す。reserved・calling のあいだだけ。arrived になったら取り消せない）
 *
 * arrived は、外部設計書にはない状態。
 * 「先に呼んだお客様がまだ来ていなくても、次のお客様を呼び出せる」ようにしたため、
 * 遅れて来たお客様が満台で入れないことがある。そのとき30分の期限を止めて、優先して待ってもらうために足した。
 */
enum ReservationStatus: string
{
    case Reserved = 'reserved';
    case Calling = 'calling';
    case Arrived = 'arrived';
    case Entering = 'entering';
    case Leaving = 'leaving';
    case Cancel = 'cancel';
    case Absence = 'absence';

    /** 画面に出す名前 */
    public function label(): string
    {
        return match ($this) {
            self::Reserved => '順番待ち',
            self::Calling => '呼び出し中',
            self::Arrived => '到着済み（台待ち）',
            self::Entering => 'プレイ中',
            self::Leaving => '退店済み',
            self::Cancel => 'キャンセル',
            self::Absence => '不在キャンセル',
        };
    }

    /**
     * 「まだ終わっていない予約」かどうか。
     * 1アカウントが同時に持てるのは、この状態の予約1件だけ。
     */
    public function isActive(): bool
    {
        return in_array($this, [self::Reserved, self::Calling, self::Arrived, self::Entering], true);
    }
}
