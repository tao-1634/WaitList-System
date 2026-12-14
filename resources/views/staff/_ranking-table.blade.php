{{--
    ダーツのランキングの表（スタッフ用）。集計ページ（上位だけ）と、ランキング一覧ページ（全員）で使う。
      $entries … RankingService::all() の形の行
--}}
<div class="relative mt-3 overflow-x-auto">
    <table class="w-full min-w-[40rem] text-left text-sm">
        <thead class="border-b border-slate-300 text-xs text-slate-500">
            <tr>
                <th class="py-2 pr-3 font-bold">順位</th>
                <th class="py-2 pr-3 font-bold">ニックネーム</th>
                <th class="py-2 pr-3 text-right font-bold">PPD</th>
                <th class="py-2 pr-3 text-right font-bold">1ラウンド平均</th>
                <th class="py-2 pr-3 font-bold">ゲーム</th>
                <th class="py-2 pr-3 text-right font-bold">獲得点数</th>
                <th class="py-2 pr-3 text-right font-bold">本数</th>
                <th class="py-2 pr-3 text-right font-bold">プレイ回数</th>
                <th class="py-2 font-bold">記録日時</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-200">
            @foreach ($entries as $entry)
                <tr @class(['bg-amber-50' => $entry['rank'] <= 3])>
                    <td class="py-2 pr-3 text-lg font-black tabular-nums">{{ $entry['rank'] }}</td>
                    <td class="py-2 pr-3 font-bold">{{ $entry['user']->nickname }}</td>
                    <td class="py-2 pr-3 text-right text-lg font-black tabular-nums">{{ number_format($entry['best']->ppd, 2) }}</td>
                    <td class="py-2 pr-3 text-right tabular-nums">{{ number_format($entry['best']->perRound(), 2) }}</td>
                    <td class="py-2 pr-3 tabular-nums">{{ $entry['best']->game->label() }}</td>
                    <td class="py-2 pr-3 text-right tabular-nums">{{ $entry['best']->points_scored }}</td>
                    <td class="py-2 pr-3 text-right tabular-nums">{{ $entry['best']->darts_thrown }}</td>
                    <td class="py-2 pr-3 text-right tabular-nums">{{ $entry['plays'] }}</td>
                    <td class="py-2 tabular-nums whitespace-nowrap">{{ $entry['best']->created_at->format('n/j H:i') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
