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
                    同じ台で一緒に投げた人は、何人でも続けて選べる（まとめて記録する）。
                    動きは resources/js/staff-score.js。
                --}}
                <div id="score-player" data-lookup-url="{{ route('staff.scores.player') }}" data-initial='@json($selectedPlayers)'>
                    <p class="field-label">プレイした人</p>
                    <p class="-mt-1 text-xs text-slate-500">同じ台で一緒に投げた人は、続けて選ぶとまとめて記録できます。もう一度押すと外れます。</p>

                    <div class="mt-3 space-y-4">
                        <div>
                            <p class="text-xs font-bold text-slate-600">ダーツをプレイ中の人から選ぶ</p>
                            @if ($candidates->isEmpty())
                                <p class="mt-1 text-sm text-slate-500">いまダーツをプレイ中の人はいません。</p>
                            @else
                                <p class="mt-1 text-xs text-slate-500">「記録◯回」は、今回の来店で記録した回数です。黄色は、{{ config('ticket.score_duplicate_minutes') }}分以内に記録がある人です。退店した人は、退店から{{ config('ticket.score_candidate_after_leave_minutes') }}分たつとここから消えます。</p>
                                <div class="mt-1 flex flex-wrap gap-2">
                                    @foreach ($candidates as $candidate)
                                        <button type="button" aria-pressed="false"
                                            @class([
                                                'inline-flex min-h-11 items-center gap-2 rounded-lg px-4 text-base font-bold ring-1 aria-pressed:bg-emerald-600 aria-pressed:text-white aria-pressed:ring-2 aria-pressed:ring-emerald-300',
                                                'bg-emerald-50 text-emerald-900 ring-emerald-400 hover:bg-emerald-100' => $candidate['playing'],
                                                'bg-slate-100 text-slate-700 ring-slate-300 hover:bg-slate-200' => ! $candidate['playing'],
                                            ])
                                            data-player-id="{{ $candidate['id'] }}" data-player-name="{{ $candidate['nickname'] }}">
                                            <span data-check aria-hidden="true" class="hidden">✓</span>
                                            @if ($candidate['table'])
                                                {{-- 遊んでいる台。同じ台の人をまとめて選びやすいように、名前の前に出す --}}
                                                <span class="rounded-lg bg-emerald-600 px-1.5 py-0.5 text-sm font-black text-white ring-1 ring-white/50">台{{ $candidate['table'] }}</span>
                                            @endif
                                            {{ $candidate['nickname'] }}
                                            <span class="text-xs font-normal">{{ $candidate['playing'] ? 'プレイ中' : '退店済み' }}</span>
                                            {{-- 今回の来店で、もう記録したか。直前（数分以内）に記録した人は目立たせる --}}
                                            @if ($candidate['recorded'] > 0)
                                                <span @class([
                                                    'rounded-lg px-1.5 py-0.5 text-xs',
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
                            <video class="mt-3 hidden w-full rounded-lg bg-black" muted playsinline></video>
                            {{-- 内側と外側のカメラの切り替え。カメラが動いているあいだだけ出る。 --}}
                            <button type="button" id="player-camera-switch" class="btn btn-quiet mt-3 hidden w-full"></button>
                        </div>
                    </div>

                    <p id="player-note" role="status" class="mt-2 text-sm text-slate-600"></p>
                </div>

                @include('staff.scores._game', ['score' => null])

                {{--
                    選んだ人ごとの「ラウンド数」「残りの点数」。選んだ人の数だけ、JSが下のひな形から行を作る。
                    送る形は players[0][id], players[0][rounds], players[0][remaining_points], players[1][...] …
                --}}
                <div id="score-rows-area">
                    <p class="field-label">ラウンド数と残りの点数</p>
                    <p id="score-rows-empty" class="rounded-lg bg-slate-50 px-4 py-3 text-sm text-slate-600 ring-1 ring-slate-300">上でプレイした人を選ぶと、ここに入力欄が出ます。</p>

                    {{-- 2人以上のとき：みんな同じラウンド数なら、ここに1回入れると全員の欄に入る --}}
                    <div id="score-rounds-all" class="mb-3 hidden rounded-lg bg-slate-50 px-3 py-3 ring-1 ring-slate-300">
                        <label for="rounds-all" class="field-label">全員のラウンド数（同じならここに入れると全員の欄に入ります）</label>
                        <input id="rounds-all" type="number" inputmode="numeric" min="1" max="333" class="field-input">
                    </div>

                    <div id="score-rows" class="space-y-3"></div>

                    <template id="score-row-template">
                        <div data-row class="rounded-lg bg-emerald-50 px-3 py-3 ring-2 ring-emerald-500">
                            <input type="hidden" data-field="id">
                            <div class="flex items-center justify-between gap-3">
                                <p class="min-w-0 truncate text-xl font-black text-emerald-900">
                                    <span data-row-name></span>
                                    <span class="text-base">様</span>
                                    <span data-row-pad-mark class="ml-1 hidden rounded-lg bg-amber-400 px-1.5 py-0.5 align-middle text-xs font-bold text-[#1c2233]">盤タップ中</span>
                                </p>
                                <button type="button" data-row-remove class="shrink-0 rounded-lg bg-white px-3 py-2 text-sm font-bold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">外す</button>
                            </div>
                            <div class="mt-2 grid grid-cols-2 gap-3">
                                <div>
                                    <label data-label="rounds" class="field-label">ラウンド数</label>
                                    <input data-field="rounds" type="number" inputmode="numeric" min="1" max="333" required class="field-input">
                                </div>
                                <div>
                                    <label data-label="remaining_points" class="field-label">残りの点数</label>
                                    <input data-field="remaining_points" type="number" inputmode="numeric" min="0" max="{{ max(array_map(fn ($g) => $g->startPoints(), $games)) }}" required class="field-input">
                                </div>
                            </div>
                        </div>
                    </template>

                    <p class="mt-2 text-xs text-slate-500">
                        ラウンド数と残りの点数は、ダーツマシンに出ている数字を、1人ずつそのまま入力します。上がった人は 0。<br>
                        獲得した点数（ゲームの点数 − 残り）とPPD（獲得した点数 ÷ 投げた本数）は、自動で計算されます。投げた本数は「ラウンド数 × 3」で数えます。
                    </p>
                </div>

                @include('staff.scores._dart-pad')

                @if ($duplicates)
                    {{--
                        直前に記録がある人がいたので、まだだれの分も保存していない。
                        別のゲームなら、もう一度押せば保存される（confirm_duplicate_for[] に確認した人のIDを入れて送る）。
                    --}}
                    <div role="alert" class="space-y-3 rounded-lg bg-amber-50 px-4 py-4 ring-2 ring-amber-400">
                        @foreach ($duplicates as $duplicate)
                            <div>
                                <p class="font-black text-amber-950">
                                    {{ $duplicate['nickname'] }}様は、{{ $duplicate['minutes_ago'] === 0 ? '1分以内' : $duplicate['minutes_ago'].'分前' }}に記録があります。まだ保存していません。
                                </p>
                                <p class="mt-1 text-sm text-amber-950">直前の記録（No.{{ $duplicate['score_id'] }}）：{{ $duplicate['summary'] }}</p>
                            </div>
                            <input type="hidden" name="confirm_duplicate_for[]" value="{{ $duplicate['player_id'] }}">
                        @endforeach
                        <p class="text-sm text-amber-950">
                            ほかのスタッフが同じゲームを記録していないか、確認してください。別のゲームなら「それでも記録する」を押してください（選んだ全員の分を保存します）。
                        </p>
                    </div>
                    <button type="submit" class="btn btn-primary w-full">それでも記録する</button>
                    {{-- やめるときは、入力した内容ごと消して最初に戻る --}}
                    <a href="{{ route('staff.scores.index') }}" class="btn btn-quiet w-full">記録しないで戻る</a>
                @else
                    <button type="submit" data-submit-label class="btn btn-primary w-full">記録する</button>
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
                                <th class="py-2 pr-3 text-right font-bold">ラウンド</th>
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
                                    <td class="py-2 pr-3 text-right tabular-nums">{{ $score->rounds() }}</td>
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
