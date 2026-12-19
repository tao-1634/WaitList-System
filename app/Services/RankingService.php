<?php

namespace App\Services;

use App\Models\DartScore;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * ダーツのランキング。
 *
 * ルール:
 *   - 301 と 501 は区別せず、1つのランキングにまとめる
 *   - 1人につき、自己ベスト（いちばんPPDが高かった回）で順位を決める
 *   - PPDが同じ人は同じ順位（1位, 2位, 2位, 4位 … と数える）
 *   - 日ごとに集計する（config ticket.ranking_daily。12/18と12/19で別々のランキング・別々の景品）。
 *     日を渡さなければ「今日」（日本時間）。日ごとにしない設定なら、全部の記録でまとめる
 */
class RankingService
{
    /**
     * 全員のランキング。
     *
     * @return Collection<int, array{rank: int, user: User, best: DartScore, plays: int}>
     */
    public function all(?CarbonInterface $day = null): Collection
    {
        // PPDの高い順に全部取ってくる。同じPPDなら、先に記録した人を上に並べる。
        // 日ごとに集計するときは、その日の記録だけ
        $day = $this->day($day);
        $scores = DartScore::query()
            ->when($day, fn ($query) => $query->whereBetween('created_at', [$day, $day->endOfDay()]))
            ->with('user:id,nickname')
            ->orderByDesc('ppd')
            ->orderBy('id')
            ->get();

        // 1人あたりのプレイ回数
        $plays = $scores->countBy('user_id');

        $rank = 0;
        $previousPpd = null;

        return $scores
            // 高い順に並んでいるので、各ユーザーの「最初の1件」が自己ベストになる
            ->unique('user_id')
            ->values()
            ->map(function (DartScore $best, int $index) use (&$rank, &$previousPpd, $plays) {
                // 前の人とPPDが違うときだけ、順位を「上から何番目か」に進める
                if ($previousPpd === null || $best->ppd !== $previousPpd) {
                    $rank = $index + 1;
                    $previousPpd = $best->ppd;
                }

                return [
                    'rank' => $rank,
                    'user' => $best->user,
                    'best' => $best,
                    'plays' => $plays[$best->user_id],
                ];
            });
    }

    /**
     * 上位だけ。
     *
     * @return Collection<int, array{rank: int, user: User, best: DartScore, plays: int}>
     */
    public function top(int $limit = 10, ?CarbonInterface $day = null): Collection
    {
        return $this->all($day)->take($limit)->values();
    }

    /**
     * その人の順位と自己ベスト。まだ記録がなければ null。
     *
     * @return array{rank: int, user: User, best: DartScore, plays: int}|null
     */
    public function entryOf(User $user, ?CarbonInterface $day = null): ?array
    {
        return $this->all($day)->first(fn (array $entry) => $entry['user']->is($user));
    }

    /**
     * マイページに出す、その人の順位のまとめ。まだ記録がなければ null。
     *
     *   entry … 自分の順位と自己ベスト（all() の1件）
     *   total … ランキングに載っている人数（「○人中」に使う）
     *   above … 自分より1つ上の順位の人（1位なら null）。「あとPPDいくつで上がれるか」に使う
     *
     * @return array{entry: array{rank: int, user: User, best: DartScore, plays: int}, total: int, above: array{rank: int, user: User, best: DartScore, plays: int}|null}|null
     */
    public function standingOf(User $user, ?CarbonInterface $day = null): ?array
    {
        $all = $this->all($day);
        $index = $all->search(fn (array $entry) => $entry['user']->is($user));

        if ($index === false) {
            return null;
        }

        $entry = $all[$index];

        // 自分より上の人のうち、いちばん下の人（同じ順位の人は「上」に数えない）
        $above = $all->take($index)->filter(fn (array $other) => $other['rank'] < $entry['rank'])->last();

        return [
            'entry' => $entry,
            'total' => $all->count(),
            'above' => $above,
        ];
    }

    /** 日ごとに集計する設定か */
    public function isDaily(): bool
    {
        return (bool) config('ticket.ranking_daily', true);
    }

    /**
     * 集計する日（その日の0:00、日本時間）。日ごとにしない設定なら null（全部の記録）。
     * 日を渡さなければ今日。
     */
    public function day(?CarbonInterface $day = null): ?CarbonImmutable
    {
        if (! $this->isDaily()) {
            return null;
        }

        return CarbonImmutable::instance($day ?? now())->setTimezone(config('app.timezone'))->startOfDay();
    }

    /**
     * 記録がある日の一覧（古い順、その日の0:00）。スタッフのランキングで日を切り替えるのに使う。
     *
     * @return list<CarbonImmutable>
     */
    public function recordedDays(): array
    {
        $timezone = config('app.timezone');

        return DartScore::query()->orderBy('created_at')->pluck('created_at')
            ->map(fn (CarbonInterface $at) => CarbonImmutable::instance($at)->setTimezone($timezone)->startOfDay())
            ->unique(fn (CarbonImmutable $day) => $day->format('Y-m-d'))
            ->values()
            ->all();
    }
}
