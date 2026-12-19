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

    /**
     * スコア入力で選べるゲーム（.env の TICKET_DARTS_GAMES。2026年度は 301 だけ）。
     * 設定が空、または知らない値しか書かれていないときは、301 だけにする。
     *
     * @return list<self>
     */
    public static function available(): array
    {
        $values = array_map('intval', (array) config('ticket.darts_games', []));
        $games = array_values(array_filter(self::cases(), fn (self $game) => in_array($game->value, $values, true)));

        return $games === [] ? [self::Game301] : $games;
    }

    /**
     * ランキングの説明に使う、対象のゲームの書き方（例：「301のゲームで」「301・501共通で」）。
     */
    public static function rankingNote(): string
    {
        $games = self::available();
        $labels = implode('・', array_map(fn (self $g) => $g->label(), $games));

        return count($games) > 1 ? "{$labels}共通で" : "{$labels}のゲームで";
    }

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
