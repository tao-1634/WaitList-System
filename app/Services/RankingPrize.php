<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * ダーツのランキングの景品の案内（config/ticket.php の ranking_prize）。
 *
 * 時刻は毎日同じ（学園祭の各日の「その日の15:30」など）。日本時間で判定する。
 * いまが締め切り前・受け取り時間中・受け取り終了後のどれかを返し、
 * マイページの順位カードで、案内の出し方を変える。
 */
class RankingPrize
{
    /** 締め切り前（順位はまだ動く） */
    public const BEFORE_CLOSE = 'before_close';

    /** 締め切った。受け取り時間はまだ（締め切りと受け取り開始のあいだがあるとき） */
    public const CLOSED = 'closed';

    /** 受け取り時間中 */
    public const PICKUP = 'pickup';

    /** その日の受け取り時間が終わった */
    public const ENDED = 'ended';

    /**
     * マイページに出す案内。景品がない設定（ranks が0以下）なら null。
     *
     * @return array{phase: string, ranks: int, close_at: string, pickup_start: string, pickup_end: string, winner: bool}|null
     */
    public function notice(?int $myRank, ?CarbonInterface $at = null): ?array
    {
        $ranks = (int) config('ticket.ranking_prize.ranks', 0);

        if ($ranks <= 0) {
            return null;
        }

        $closeAt = $this->time('close_at', '15:30');
        $pickupStart = $this->time('pickup_start', '15:30');
        $pickupEnd = $this->time('pickup_end', '16:00');

        return [
            'phase' => $this->phase($at, $closeAt, $pickupStart, $pickupEnd),
            'ranks' => $ranks,
            'close_at' => $closeAt,
            'pickup_start' => $pickupStart,
            'pickup_end' => $pickupEnd,
            // 同じPPDで同順位の人は、どちらも対象（3位が2人なら2人とも）
            'winner' => $myRank !== null && $myRank <= $ranks,
        ];
    }

    private function phase(?CarbonInterface $at, string $closeAt, string $pickupStart, string $pickupEnd): string
    {
        $timezone = config('app.timezone');
        $now = CarbonImmutable::instance($at ?? now())->setTimezone($timezone);
        $today = fn (string $time) => CarbonImmutable::parse($now->format('Y-m-d').' '.$time, $timezone);

        if ($now->lessThan($today($closeAt))) {
            return self::BEFORE_CLOSE;
        }

        if ($now->greaterThanOrEqualTo($today($pickupEnd))) {
            return self::ENDED;
        }

        return $now->greaterThanOrEqualTo($today($pickupStart)) ? self::PICKUP : self::CLOSED;
    }

    /**
     * 設定の時刻（'H:i'）。書き間違えていたら、決まっている既定の時刻を使う（画面を壊さない）。
     */
    private function time(string $key, string $default): string
    {
        $value = trim((string) config("ticket.ranking_prize.{$key}", $default));

        return preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $value) ? sprintf('%05s', $value) : $default;
    }
}
