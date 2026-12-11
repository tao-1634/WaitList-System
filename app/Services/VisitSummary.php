<?php

namespace App\Services;

use App\Enums\GameType;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Support\Collection;

/**
 * 来店の集計（日ごと・ゲームごと）。学園祭のあとの振り返りに使う。
 */
class VisitSummary
{
    /**
     * @return Collection<int, array{date: string, game: GameType, issued: int, entered_groups: int, entered_people: int, cancelled: int, absent: int, average_wait_minutes: ?float, entry_fees: int, extended: int, extension_fees: int}>
     */
    public function rows(): Collection
    {
        // 件数は多くても数百件なので、全部読み込んでPHP側で集計する
        // （SQLの日付関数はMySQLとSQLiteで書き方が違うため、そこに頼らない）
        return Reservation::query()
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Reservation $r) => $r->created_at->format('Y-m-d').'|'.$r->game_type->value)
            ->map(function (Collection $group) {
                /** @var Reservation $first */
                $first = $group->first();

                $entered = $group->whereNotNull('checked_in_at');
                $called = $group->whereNotNull('called_at');

                return [
                    'date' => $first->created_at->format('Y-m-d'),
                    'game' => $first->game_type,
                    'issued' => $group->count(),
                    'entered_groups' => $entered->count(),
                    'entered_people' => (int) $entered->sum('party_size'),
                    'cancelled' => $group->where('status', ReservationStatus::Cancel)->count(),
                    'absent' => $group->where('status', ReservationStatus::Absence)->count(),
                    // 入店のときに受け取った料金の合計（円）
                    'entry_fees' => (int) $group->sum('entry_fee'),
                    // 延長した組数と、追加料金の合計（円）
                    'extended' => $group->whereNotNull('extended_at')->count(),
                    'extension_fees' => (int) $group->sum('extension_fee'),
                    // 待ち時間 = 整理券の発行から、呼び出されるまで
                    'average_wait_minutes' => $called->isEmpty()
                        ? null
                        : round($called->avg(fn (Reservation $r) => $r->created_at->diffInSeconds($r->called_at, true) / 60), 1),
                ];
            })
            ->sortBy([['date', 'asc'], [fn (array $row) => $row['game']->value, 'asc']])
            ->values();
    }
}
