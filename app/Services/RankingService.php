<?php

namespace App\Services;

use App\Models\DartScore;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * ダーツのランキング。
 *
 * ルール:
 *   - 301 と 501 は区別せず、1つのランキングにまとめる
 *   - 1人につき、自己ベスト（いちばんPPDが高かった回）で順位を決める
 *   - PPDが同じ人は同じ順位（1位, 2位, 2位, 4位 … と数える）
 */
class RankingService
{
    /**
     * 全員のランキング。
     *
     * @return Collection<int, array{rank: int, user: User, best: DartScore, plays: int}>
     */
    public function all(): Collection
    {
        // PPDの高い順に全部取ってくる。同じPPDなら、先に記録した人を上に並べる。
        $scores = DartScore::query()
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
    public function top(int $limit = 10): Collection
    {
        return $this->all()->take($limit)->values();
    }

    /**
     * その人の順位と自己ベスト。まだ記録がなければ null。
     *
     * @return array{rank: int, user: User, best: DartScore, plays: int}|null
     */
    public function entryOf(User $user): ?array
    {
        return $this->all()->first(fn (array $entry) => $entry['user']->is($user));
    }
}
