<?php

namespace App\Enums;

/**
 * ゲーム種別。DBには 'darts' / 'minigame' / 'billiards' の文字列で保存する。
 * 並び順（case の順）が、整理券の選択肢と店舗画面の列の順になる。
 *
 * 今年どのゲームを出店するかは .env の TICKET_GAMES で決める（config/ticket.php の games）。
 * 出店しないゲームも、ここからは消さない。DBに残っている過去の整理券を読めるようにするため。
 */
enum GameType: string
{
    case Darts = 'darts';
    case Minigame = 'minigame';
    // 2026年度は出店しない（初期値の TICKET_GAMES に入っていない）。.env に書けば戻せる
    case Billiards = 'billiards';

    /** 画面に出す名前 */
    public function label(): string
    {
        return match ($this) {
            self::Darts => 'ダーツ',
            self::Minigame => 'ミニゲーム',
            self::Billiards => 'ビリヤード',
        };
    }

    /** 同時にプレイできる組数（台数） */
    public function tables(): int
    {
        return (int) config("ticket.tables.{$this->value}", 1);
    }

    /**
     * 1回のプレイ時間（分）。決まっていないゲームは null。
     * 整理券の選択肢に「1回30分」と出し、店舗画面に終了予定の時刻を出すのに使う。
     */
    public function playMinutes(): ?int
    {
        $minutes = (int) config("ticket.play_minutes.{$this->value}", 0);

        return $minutes > 0 ? $minutes : null;
    }

    /**
     * 入店のときに受け取る料金（1人あたり・円）。料金を決めていないゲームは null。
     * 組で受け取る金額は Reservation::entryFeeQuote()（人数 × この金額）。
     */
    public function entryFeePerPerson(): ?int
    {
        $fee = (int) config("ticket.entry_fee_per_person.{$this->value}", 0);

        return $fee > 0 ? $fee : null;
    }

    /**
     * 延長の追加料金（1人あたり・円）。延長できないゲームは null。
     */
    public function extensionFeePerPerson(): ?int
    {
        $fee = (int) config("ticket.extension_fee_per_person.{$this->value}", 0);

        return $fee > 0 ? $fee : null;
    }

    /** 出店しているか（整理券を発行できるか） */
    public function isEnabled(): bool
    {
        return in_array($this, self::enabled(), true);
    }

    /**
     * 出店しているゲーム（並び順は case の順）。
     *
     * 設定が空、または知らない名前しか書かれていないときは、全部のゲームを返す。
     * 書き間違いで「どのゲームも整理券を取れない」状態になるのを防ぐため。
     *
     * @return list<self>
     */
    public static function enabled(): array
    {
        $names = (array) config('ticket.games', []);
        $games = array_values(array_filter(self::cases(), fn (self $game) => in_array($game->value, $names, true)));

        return $games === [] ? self::cases() : $games;
    }

    /**
     * 店の名前に使う、出店ゲームの並び（例：「ダーツ＆ビリヤード」「ダーツ」）。
     */
    public static function shopName(string $separator = '＆'): string
    {
        return implode($separator, array_map(fn (self $game) => $game->label(), self::enabled()));
    }
}
