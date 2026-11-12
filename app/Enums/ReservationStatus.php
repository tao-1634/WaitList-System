<?php

namespace App\Enums;

/**
 * 予約のステータス（外部設計書 4.1 の6種類）。
 *
 *   reserved → calling → entering → leaving
 *      │          └──→ absence（30分経過 or 店舗が不在にする）
 *      └──→ cancel（本人が取り消す。calling 中も取り消せる）
 */
enum ReservationStatus: string
{
    case Reserved = 'reserved';
    case Calling = 'calling';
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
        return in_array($this, [self::Reserved, self::Calling, self::Entering], true);
    }
}
