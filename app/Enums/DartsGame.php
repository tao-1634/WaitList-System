<?php

namespace App\Enums;

/**
 * ダーツの01（ゼロワン）ゲームの種類。
 * 値は「スタートの点数」。この点数から減らしていき、ちょうど0にしたら上がり。
 */
enum DartsGame: int
{
    case Game301 = 301;
    case Game501 = 501;

    /** 画面に出す名前 */
    public function label(): string
    {
        return (string) $this->value;
    }

    /** スタートの点数 */
    public function startPoints(): int
    {
        return $this->value;
    }
}
