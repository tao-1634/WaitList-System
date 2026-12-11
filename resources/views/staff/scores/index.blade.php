@extends('layouts.app')

@section('title', 'スコア入力')

@section('content')
    @include('staff._nav')

    @include('staff._heading', ['eyebrow' => 'DARTS SCORE', 'title' => 'ダーツのスコア入力'])

    <div class="space-y-5">
        {{-- ---- 入力フォーム ---- --}}
        <section class="card max-w-xl">
            <form method="POST" action="{{ route('staff.scores.store') }}" class="space-y-5">
                @csrf

                {{--
                    プレイした人。選び方は「プレイ中の人のボタン」か「会員証QRの読み取り」だけ。
                    名前を手で打てないようにして、打ちまちがいで別の人に記録されるのを防ぐ。
                    動きは resources/js/staff-score.js。
                --}}
                <div id="score-player" data-lookup-url="{{ route('staff.scores.player') }}">
                    <p class="field-label">プレイした人</p>
                    <input type="hidden" name="player_id" value="{{ $selectedPlayer?->id }}">

                    {{-- 選んだあと --}}
                    <div id="player-selected" @class(['flex items-center justify-between gap-3 rounded-xl bg-emerald-50 px-4 py-3 ring-2 ring-emerald-500', 'hidden' => ! $selectedPlayer])>
                        <p class="min-w-0 truncate text-2xl font-black text-emerald-900">
                            <span id="player-selected-name">{{ $selectedPlayer?->nickname }}</span>
                            <span class="text-base">様</span>
                        </p>
                        <button type="button" id="player-clear" class="shrink-0 rounded-lg bg-white px-3 py-2 text-sm font-bold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">選び直す</button>
                    </div>

                    {{-- 選ぶ前 --}}
                    <div id="player-chooser" @class(['space-y-4', 'hidden' => $selectedPlayer])>
                        <div>
                            <p class="text-xs font-bold text-slate-600">ダーツをプレイ中の人から選ぶ</p>
                            @if ($candidates->isEmpty())
                                <p class="mt-1 text-sm text-slate-500">いまダーツをプレイ中の人はいません。</p>
                            @else
                                <p class="mt-1 text-xs text-slate-500">「記録◯回」は、今回の来店で記録した回数です。黄色は、{{ config('ticket.score_duplicate_minutes') }}分以内に記録がある人です。</p>
                                <div class="mt-1 flex flex-wrap gap-2">
                                    @foreach ($candidates as $candidate)
                                        <button type="button"
                                            @class([
                                                'inline-flex min-h-11 items-center gap-2 rounded-xl px-4 text-base font-bold ring-1',
                                                'bg-emerald-50 text-emerald-900 ring-emerald-400 hover:bg-emerald-100' => $candidate['playing'],
                                                'bg-slate-100 text-slate-700 ring-slate-300 hover:bg-slate-200' => ! $candidate['playing'],
                                            ])
                                            data-player-id="{{ $candidate['id'] }}" data-player-name="{{ $candidate['nickname'] }}">
                                            {{ $candidate['nickname'] }}
                                            <span class="text-xs font-normal">{{ $candidate['playing'] ? 'プレイ中' : '退店済み' }}</span>
                                            {{-- 今回の来店で、もう記録したか。直前（数分以内）に記録した人は目立たせる --}}
                                            @if ($candidate['recorded'] > 0)
                                                <span @class([
                                                    'rounded-md px-1.5 py-0.5 text-xs',
                                                    'bg-amber-400 font-bold text-[#1c2233]' => $candidate['recent'],
                                                    'bg-black/20 font-normal text-slate-600' => ! $candidate['recent'],
                                                ])>記録{{ $candidate['recorded'] }}回・最後 {{ $candidate['last_recorded_at']->format('H:i') }}</span>
                                            @endif
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div>
                            <p class="text-xs font-bold text-slate-600">上にいない人（同じ組の人など）は、会員証QRを読み取る</p>
                            <button type="button" id="player-camera" class="btn btn-quiet mt-1 w-full">会員証QRを読み取る</button>
                            <video class="mt-3 hidden w-full rounded-xl bg-black" muted playsinline></video>
                            {{-- 内側と外側のカメラの切り替え。カメラが動いているあいだだけ出る。 --}}
                            <button type="button" id="player-camera-switch" class="btn btn-quiet mt-3 hidden w-full"></button>
                        </div>
                    </div>

                    <p id="player-note" role="status" class="mt-2 text-sm text-slate-600"></p>
                </div>

                @include('staff.scores._fields', ['score' => null])

                @include('staff.scores._dart-pad')

                @if ($duplicate = session('duplicate'))
                    {{--
                        同じ人の記録が直前にあったので、まだ保存していない。
                        別のゲームなら、もう一度押せば保存される（confirm_duplicate_for にその人のIDを入れて送る）。
                    --}}
                    <div role="alert" class="rounded-xl bg-amber-50 px-4 py-4 ring-2 ring-amber-400">
                        <p class="font-black text-amber-950">
                            {{ $duplicate['nickname'] }}様は、{{ $duplicate['minutes_ago'] === 0 ? '1分以内' : $duplicate['minutes_ago'].'分前' }}に記録があります。まだ保存していません。
                        </p>
                        <p class="mt-1 text-sm text-amber-950">直前の記録（No.{{ $duplicate['score_id'] }}）：{{ $duplicate['summary'] }}</p>
                        <p class="mt-2 text-sm text-amber-950">
                            ほかのスタッフが同じゲームを記録していないか、確認してください。別のゲームなら「それでも記録する」を押してください。
                        </p>
                    </div>
                    <input type="hidden" name="confirm_duplicate_for" value="{{ $duplicate['player_id'] }}">
                    <button type="submit" class="btn btn-primary w-full">それでも記録する</button>
                    {{-- やめるときは、入力した内容ごと消して最初に戻る --}}
                    <a href="{{ route('staff.scores.index') }}" class="btn btn-quiet w-full">記録しないで戻る</a>
                @else
                    <button type="submit" class="btn btn-primary w-full">記録する</button>
                @endif
            </form>
        </section>

        {{-- ---- 記録の一覧 ---- --}}
        <section class="card min-w-0">
            <h2 class="text-lg font-bold">記録の一覧（新しい順）</h2>

            @if ($scores->isEmpty())
                <p class="mt-3 text-sm text-slate-500">まだ記録がありません。</p>
            @else
                {{--
                    横に長い表は、この枠の中だけで横にスクロールさせる。
                    relative は、表の中の見えない文字（sr-only。位置を絶対指定している）が枠の外にはみ出して、
                    ページ全体を横にスクロールさせてしまうのを防ぐため。
                --}}
                <div class="relative mt-3 overflow-x-auto">
                    <table class="w-full min-w-[36rem] text-left text-sm">
                        <thead class="border-b border-slate-300 text-xs text-slate-500">
                            <tr>
                                <th class="py-2 pr-3 font-bold">No.</th>
                                <th class="py-2 pr-3 font-bold">時刻</th>
                                <th class="py-2 pr-3 font-bold">ニックネーム</th>
                                <th class="py-2 pr-3 font-bold">ゲーム</th>
                                <th class="py-2 pr-3 text-right font-bold">本数</th>
                                <th class="py-2 pr-3 text-right font-bold">残り</th>
                                <th class="py-2 pr-3 text-right font-bold">獲得</th>
                                <th class="py-2 pr-3 text-right font-bold">PPD</th>
                                <th class="py-2 font-bold"><span class="sr-only">操作</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($scores as $score)
                                <tr>
                                    <td class="py-2 pr-3 tabular-nums text-slate-500">{{ $score->id }}</td>
                                    <td class="py-2 pr-3 tabular-nums whitespace-nowrap">{{ $score->created_at->format('n/j H:i') }}</td>
                                    <td class="py-2 pr-3 font-bold">{{ $score->user->nickname }}</td>
                                    <td class="py-2 pr-3 tabular-nums">{{ $score->game->label() }}</td>
                                    <td class="py-2 pr-3 text-right tabular-nums">{{ $score->darts_thrown }}</td>
                                    <td class="py-2 pr-3 text-right tabular-nums">{{ $score->remaining_points }}</td>
                                    <td class="py-2 pr-3 text-right tabular-nums">{{ $score->points_scored }}</td>
                                    <td class="py-2 pr-3 text-right font-black tabular-nums">{{ number_format($score->ppd, 2) }}</td>
                                    <td class="py-2 whitespace-nowrap text-right">
                                        <a href="{{ route('staff.scores.edit', $score) }}" class="font-bold text-indigo-700 underline">修正</a>
                                        <form method="POST" action="{{ route('staff.scores.destroy', $score) }}" class="ml-2 inline"
                                            onsubmit="return confirm('No.{{ $score->id }} の記録を削除します。よろしいですか？');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="font-bold text-rose-700 underline">削除</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">{{ $scores->links() }}</div>
            @endif
        </section>
    </div>
@endsection
