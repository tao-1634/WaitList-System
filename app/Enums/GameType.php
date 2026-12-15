<?php

namespace App\Enums;

/**
 * ゲーム種別。DBには 'darts' / 'billiards' / 'table_soccer' / 'air_hockey' / 'minigame' の文字列で保存する。
 * 並び順（case の順）が、整理券の選択肢と店舗画面の列の順になる。
 *
 * ミニゲームは、台の種類ごとに別のゲームとして扱う（ビリヤード・テーブルサッカー・エアホッケー）。
 * 種類ごとに順番待ちの列・台数・1組の人数の上限がある。
 * 整理券は「ダーツ」で1枚、「ミニゲーム（どれか1種類）」で1枚まで同時に持てる（group() が同じものは1枚まで）。
 *
 * 今年どのゲームを出店するかは .env の TICKET_GAMES で決める（config/ticket.php の games）。
 * 出店しないゲームも、ここからは消さない。DBに残っている過去の整理券を読めるようにするため。
 */
enum GameType: string
{
    case Darts = 'darts';
    case Billiards = 'billiards';
    case TableSoccer = 'table_soccer';
    case AirHockey = 'air_hockey';
    // 2026-12-15 まで使っていた「ミニゲーム（種類を分けない）」。過去の整理券を読むためだけに残す。
    // TICKET_GAMES に minigame と書くと、上の3種類（ビリヤード・テーブルサッカー・エアホッケー）を出店する意味になる
    case Minigame = 'minigame';

    /** TICKET_GAMES に「minigame」と書いたときに出店する、ミニゲームの種類 */
    private const MINIGAME_KINDS = [self::Billiards, self::TableSoccer, self::AirHockey];

    /** 画面に出す名前 */
    public function label(): string
    {
        return match ($this) {
            self::Darts => 'ダーツ',
            self::Billiards => 'ビリヤード',
            self::TableSoccer => 'テーブルサッカー',
            self::AirHockey => 'エアホッケー',
            self::Minigame => 'ミニゲーム',
        };
    }

    /** 選択肢の英語の小見出し（例：DARTS、MINIGAME） */
    public function caption(): string
    {
        return $this->isMinigame() ? 'MINIGAME' : strtoupper($this->value);
    }

    /** ミニゲーム（ビリヤード・テーブルサッカー・エアホッケー、昔の「ミニゲーム」）か */
    public function isMinigame(): bool
    {
        return $this !== self::Darts;
    }

    /**
     * 整理券の「枠」。同じ枠の整理券は、1人1枚まで（代表者・同行者あわせて）。
     * ダーツの枠と、ミニゲームの枠がある（ダーツを待つあいだに、ミニゲームのどれか1つで遊べる）。
     */
    public function group(): string
    {
        return $this->isMinigame() ? 'minigame' : 'darts';
    }

    /** 枠の名前（「ダーツ」「ミニゲーム」） */
    public function groupLabel(): string
    {
        return $this->isMinigame() ? 'ミニゲーム' : 'ダーツ';
    }

    /**
     * 同じ枠のゲーム（自分も含む）。「同じ枠の整理券を持っているか」をDBで調べるときに whereIn で使う。
     *
     * @return list<self>
     */
    public function sameGroup(): array
    {
        return array_values(array_filter(self::cases(), fn (self $game) => $game->group() === $this->group()));
    }

    /** 同時にプレイできる組数（台数） */
    public function tables(): int
    {
        return (int) config("ticket.tables.{$this->value}", 1);
    }

    /** 1組の人数の上限 */
    public function maxPartySize(): int
    {
        return max(1, (int) config("ticket.max_party_size.{$this->value}", 4));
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
     * 「minigame」は、ミニゲームの3種類（ビリヤード・テーブルサッカー・エアホッケー）をまとめて出店する意味。
     * 種類を選ぶときは、billiards / table_soccer / air_hockey を書く。
     *
     * 設定が空、または知らない名前しか書かれていないときは、ダーツとミニゲーム3種類を返す。
     * 書き間違いで「どのゲームも整理券を取れない」状態になるのを防ぐため。
     *
     * @return list<self>
     */
    public static function enabled(): array
    {
        $names = (array) config('ticket.games', []);
        $wanted = [];
        foreach ($names as $name) {
            $wanted = [...$wanted, ...($name === self::Minigame->value ? self::MINIGAME_KINDS : array_filter([self::tryFrom((string) $name)]))];
        }

        $games = array_values(array_filter(self::cases(), fn (self $game) => in_array($game, $wanted, true)));

        return $games === [] ? [self::Darts, ...self::MINIGAME_KINDS] : $games;
    }

    /**
     * まだ整理券を受け取れる、出店中のゲーム。
     * 関わっている整理券（代表者・同行者）と同じ枠のゲームは除く（例：ビリヤードを持っていれば、ミニゲームは全部除く）。
     *
     * @param  list<self>  $held  関わっている整理券のゲーム
     * @return list<self>
     */
    public static function availableFor(array $held): array
    {
        $heldGroups = array_map(fn (self $game) => $game->group(), $held);

        return array_values(array_filter(self::enabled(), fn (self $game) => ! in_array($game->group(), $heldGroups, true)));
    }

    /**
     * 店の名前に使う、出店ゲームの並び（例：「ダーツ＆ミニゲーム」「ダーツ」）。
     * ミニゲームは種類が多いので、まとめて「ミニゲーム」と出す。
     */
    public static function shopName(string $separator = '＆'): string
    {
        return implode($separator, array_values(array_unique(array_map(fn (self $game) => $game->groupLabel(), self::enabled()))));
    }
}
