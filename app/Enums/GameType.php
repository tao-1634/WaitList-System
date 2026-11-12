<?php

namespace App\Enums;

/**
 * ゲーム種別。DBには 'darts' / 'billiards' の文字列で保存する。
 */
enum GameType: string
{
    case Darts = 'darts';
    case Billiards = 'billiards';

    /** 画面に出す名前 */
    public function label(): string
    {
        return match ($this) {
            self::Darts => 'ダーツ',
            self::Billiards => 'ビリヤード',
        };
    }

    /** 同時にプレイできる組数（台数） */
    public function tables(): int
    {
        return (int) config("ticket.tables.{$this->value}", 1);
    }
}
