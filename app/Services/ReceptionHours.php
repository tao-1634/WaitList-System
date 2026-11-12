<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * 予約の受付時間（config/ticket.php の reception）を判定する。
 */
class ReceptionHours
{
    public function isOpen(?CarbonInterface $at = null): bool
    {
        if (config('ticket.reception.always_open')) {
            return true;
        }

        $at ??= now();

        foreach ($this->periods() as [$start, $end]) {
            // 開始時刻ちょうどは受付中、終了時刻ちょうどは受付終了
            if ($at->greaterThanOrEqualTo($start) && $at->lessThan($end)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 画面に出す受付時間の一覧（例: "12/18 10:00〜16:00"）。
     *
     * @return list<string>
     */
    public function labels(): array
    {
        return array_map(
            fn (array $period) => $period[0]->format('n/j H:i').'〜'.$period[1]->format('H:i'),
            $this->periods(),
        );
    }

    /**
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function periods(): array
    {
        $timezone = config('app.timezone');

        return array_map(
            fn (array $period) => [
                CarbonImmutable::parse($period['start'], $timezone),
                CarbonImmutable::parse($period['end'], $timezone),
            ],
            config('ticket.reception.periods', []),
        );
    }
}
