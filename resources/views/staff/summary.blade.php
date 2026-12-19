@extends('layouts.app')

@section('title', '集計')

@section('content')
    @include('staff._nav')

    @include('staff._heading', ['eyebrow' => 'SUMMARY', 'title' => '集計'])

    <div class="space-y-5">
        {{-- ---- ダーツのランキング（上位10人。全員は「ランキング」のページ＝staff.ranking） ---- --}}
        <section class="card">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold">ダーツ ランキング（{{ $rankingDay ? $rankingDay->format('n/j').'・' : '' }}上位10人）</h2>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ \App\Enums\DartsGame::rankingNote() }}、1人につき自己ベストのPPDで順位を決めます。@if ($rankingDay)日ごとの集計で、今日の記録だけで順位を付けています（ほかの日は「全員のランキングを見る」で切り替え）。@endif 参加 {{ $ranking->count() }}人・記録 {{ $scoreCount }}件。
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('staff.ranking') }}" class="btn btn-primary">全員のランキングを見る</a>
                    <a href="{{ route('staff.summary.ranking-csv') }}" class="btn btn-quiet">ランキングをCSVで保存</a>
                    <a href="{{ route('staff.summary.scores-csv') }}" class="btn btn-quiet">全記録をCSVで保存</a>
                </div>
            </div>

            @if ($ranking->isEmpty())
                <p class="mt-3 text-sm text-slate-500">まだ記録がありません。</p>
            @else
                @include('staff._ranking-table', ['entries' => $ranking->take(10)])
            @endif
        </section>

        {{-- ---- 来店の集計 ---- --}}
        <section class="card">
            <h2 class="text-lg font-bold">来店の集計（日ごと・ゲームごと）</h2>
            <p class="mt-1 text-xs text-slate-500">平均待ち時間は、整理券の発行から呼び出しまでの時間です。</p>

            @if ($visits->isEmpty())
                <p class="mt-3 text-sm text-slate-500">まだ整理券が発行されていません。</p>
            @else
                <div class="relative mt-3 overflow-x-auto">
                    <table class="w-full min-w-[36rem] text-left text-sm">
                        <thead class="border-b border-slate-300 text-xs text-slate-500">
                            <tr>
                                <th class="py-2 pr-3 font-bold">日付</th>
                                <th class="py-2 pr-3 font-bold">ゲーム</th>
                                <th class="py-2 pr-3 text-right font-bold">発行</th>
                                <th class="py-2 pr-3 text-right font-bold">入店（組）</th>
                                <th class="py-2 pr-3 text-right font-bold">入店（人）</th>
                                <th class="py-2 pr-3 text-right font-bold">キャンセル</th>
                                <th class="py-2 pr-3 text-right font-bold">不在</th>
                                <th class="py-2 pr-3 text-right font-bold">料金</th>
                                <th class="py-2 pr-3 text-right font-bold">延長</th>
                                <th class="py-2 pr-3 text-right font-bold">延長料金</th>
                                <th class="py-2 text-right font-bold">平均待ち時間</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($visits as $row)
                                <tr>
                                    <td class="py-2 pr-3 tabular-nums whitespace-nowrap">{{ $row['date'] }}</td>
                                    <td class="py-2 pr-3 font-bold">{{ $row['game']->label() }}</td>
                                    <td class="py-2 pr-3 text-right tabular-nums">{{ $row['issued'] }}</td>
                                    <td class="py-2 pr-3 text-right tabular-nums">{{ $row['entered_groups'] }}</td>
                                    <td class="py-2 pr-3 text-right tabular-nums">{{ $row['entered_people'] }}</td>
                                    <td class="py-2 pr-3 text-right tabular-nums">{{ $row['cancelled'] }}</td>
                                    <td class="py-2 pr-3 text-right tabular-nums">{{ $row['absent'] }}</td>
                                    <td class="py-2 pr-3 text-right tabular-nums whitespace-nowrap">{{ number_format($row['entry_fees']) }}円</td>
                                    <td class="py-2 pr-3 text-right tabular-nums">{{ $row['extended'] }}</td>
                                    <td class="py-2 pr-3 text-right tabular-nums whitespace-nowrap">{{ number_format($row['extension_fees']) }}円</td>
                                    <td class="py-2 text-right tabular-nums">
                                        {{ $row['average_wait_minutes'] === null ? '—' : number_format($row['average_wait_minutes'], 1).'分' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
