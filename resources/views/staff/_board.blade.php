{{-- 待機列の本体。ゲームごとに「呼び出し中」「到着済み」「プレイ中」「順番待ち」を並べる。
     ダーツとミニゲーム（ビリヤード・テーブルサッカー・エアホッケー）は、見出しと線で区切って別のまとまりにする。 --}}
@php
    $groups = $board->groupBy(fn (array $lane) => $lane['game']->group());
@endphp
{{-- 横画面（iPad横・PC）では、ダーツ（左）とミニゲーム（右）を左右に並べる。縦画面では上下に並べる。
     左右に並べるときの幅：ダーツ1列分、ミニゲーム2列分（ミニゲームの3種類は2列で並ぶ）。
     画面の幅はレイアウトで上限があるので、広い画面でも4列にはしない（1列が細くなりすぎるため）。 --}}
@php
    $sideBySide = $groups->count() > 1;
@endphp
<div @class([
    'grid gap-10 items-start',
    'lg:landscape:grid-cols-3 lg:landscape:gap-6' => $sideBySide,
])>
@foreach ($groups as $lanes)
    <div @class([
        'min-w-0 space-y-4',
        'lg:landscape:col-span-2' => $sideBySide && $lanes->first()['game']->isMinigame(),
    ]) aria-labelledby="board-group-{{ $lanes->first()['game']->group() }}">
        @if ($groups->count() > 1)
            {{-- まとまりの見出し（例：「ミニゲーム ビリヤード・テーブルサッカー・エアホッケー」）と区切り線 --}}
            <div class="flex items-center gap-4 border-t-4 border-cyan-400 pt-4">
                <h2 id="board-group-{{ $lanes->first()['game']->group() }}" class="text-2xl font-black tracking-wide">{{ $lanes->first()['game']->groupLabel() }}</h2>
                @if ($lanes->first()['game']->isMinigame())
                    <p class="text-sm font-bold text-slate-500">{{ $lanes->map(fn (array $lane) => $lane['game']->label())->implode('・') }}</p>
                @endif
            </div>
        @endif
<div @class(['grid gap-5', 'md:grid-cols-2' => $lanes->count() > 1])>
    @foreach ($lanes as $lane)
        @php
            $game = $lane['game'];
        @endphp

        {{-- min-w-0：長いニックネームがあっても、カードが画面の幅からはみ出さないようにする --}}
        <section class="card min-w-0 space-y-5">
            <header>
                {{-- 見出し「ダーツ」の下のダーツの列は、同じ名前を2回出さない --}}
                @if ($groups->count() === 1 || $game->isMinigame())
                    <h3 class="text-xl font-bold">{{ $game->label() }}</h3>
                @endif
                {{-- 台の使われ方。「プレイ中＋空き＝台数」になる。呼び出し中は、まだ来ていない組数。 --}}
                <dl class="mt-2 grid grid-cols-4 gap-2 text-center text-sm">
                    <div class="rounded-lg bg-emerald-50 py-2 ring-1 ring-emerald-200">
                        <dt class="text-xs text-slate-600">プレイ中</dt>
                        <dd class="text-xl font-black tabular-nums">{{ $lane['playing']->count() }}<span class="text-sm font-bold text-slate-500"> / {{ $lane['tables'] }}台</span></dd>
                    </div>
                    <div class="rounded-lg bg-amber-50 py-2 ring-2 ring-amber-200">
                        <dt class="text-xs text-slate-600">呼び出し中</dt>
                        <dd class="text-xl font-black tabular-nums text-amber-400">{{ $lane['calling']->count() }}<span class="text-sm font-bold text-slate-500">組</span></dd>
                    </div>
                    <div class="rounded-lg bg-slate-50 py-2 ring-1 ring-slate-200">
                        <dt class="text-xs text-slate-600">空き</dt>
                        <dd class="text-xl font-black tabular-nums">{{ $lane['free'] }}<span class="text-sm font-bold text-slate-500">台</span></dd>
                    </div>
                    <div class="rounded-lg bg-slate-50 py-2 ring-1 ring-slate-200">
                        <dt class="text-xs text-slate-600">順番待ち</dt>
                        <dd class="text-xl font-black tabular-nums">{{ $lane['waiting']->count() }}<span class="text-sm font-bold text-slate-500">組</span></dd>
                    </div>
                </dl>

                {{-- 台ごとに、どの組がプレイ中か。押すと下の「プレイ中」のその組へ移動する --}}
                <ul class="mt-3 grid grid-cols-[repeat(auto-fill,minmax(8.5rem,1fr))] gap-2" aria-label="{{ $game->label() }}の台ごとの状況">
                    @foreach ($lane['tableMap'] as $no => $atTable)
                        <li class="min-w-0">
                            @if ($atTable)
                                <a href="#playing-{{ $atTable->id }}" class="block h-full rounded-lg bg-emerald-50 px-3 py-2 ring-2 ring-emerald-400 hover:bg-emerald-100">
                                    <span class="flex items-baseline justify-between gap-2">
                                        <span class="text-xl font-black">台{{ $no }}</span>
                                        <span class="text-sm font-bold tabular-nums">{{ $atTable->id }}番</span>
                                    </span>
                                    <span class="block truncate text-sm font-bold">{{ collect([$atTable->user])->concat($atTable->companions)->pluck('nickname')->implode('・') }}</span>
                                    <span class="block text-xs text-slate-600">{{ $atTable->party_size }}名・{{ $atTable->checked_in_at->format('H:i') }} 入店</span>
                                </a>
                            @else
                                <span class="block h-full rounded-lg bg-slate-50 px-3 py-2 ring-1 ring-slate-200">
                                    <span class="block text-xl font-black text-slate-500">台{{ $no }}</span>
                                    <span class="block text-sm font-bold text-slate-500">空き</span>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
                {{-- プレイ中なのに台が決まっていない組（この表示を入れる前に入店した組など）。下の「台を変える」で選んでもらう --}}
                @if ($lane['unassigned']->isNotEmpty())
                    <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm font-bold text-amber-900 ring-1 ring-amber-300">
                        ⚠ 台が決まっていない組：{{ $lane['unassigned']->map(fn ($r) => "{$r->id}番")->implode('、') }}。下の「プレイ中」で、遊んでいる台を選んでください。
                    </p>
                @endif
            </header>

            {{-- 呼び出し中（まだ来ていないお客様。何組いてもよい） --}}
            <div class="rounded-lg bg-amber-50 p-4 ring-2 ring-amber-200">
                <h3 class="text-base font-bold text-amber-400">呼び出し中（来店を待っています）</h3>

                @forelse ($lane['calling'] as $reservation)
                    {{-- flex-wrap：メンバーの一覧（w-full）だけを、次の行に横幅いっぱいで出す --}}
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-white p-3 ring-1 ring-amber-200/40">
                        <div class="min-w-0">
                            <span class="text-2xl font-black tabular-nums">{{ $reservation->id }}</span>番
                            <span class="ml-1 font-bold">グループ</span>
                            <span class="text-sm text-slate-600">（{{ $reservation->party_size }}名）</span>
                            <span class="block text-sm text-slate-600">
                                {{ $reservation->called_at->format('H:i') }} 呼び出し・
                                <span class="font-bold tabular-nums text-slate-900" data-deadline="{{ $reservation->callDeadline()->getTimestampMs() }}"></span>で自動取り消し
                            </span>
                            {{-- ほかのゲームをプレイ中の組は、そのゲームを退店するまで入店できない --}}
                            @if ($busy = $lane['blockedByPlay'][$reservation->id] ?? null)
                                <span class="mt-1 block text-sm font-bold text-amber-900">⚠ {{ $busy }}をプレイ中のため、入店できません。続けたいときは「保留」を押してください。</span>
                            @endif
                        </div>
                        <div class="flex shrink-0 gap-2">
                            {{-- 保留：お客様がほかのゲームを続けたいときなど。呼び出しをやめて、順番待ちの最優先に戻す --}}
                            <form method="POST" action="{{ route('staff.hold', $reservation) }}"
                                onsubmit="return confirm('{{ $reservation->id }}番の呼び出しを保留にします。順番待ちの最優先に戻り、次に呼び出すときに最初に呼ばれます。よろしいですか？');">
                                @csrf
                                <button type="submit" class="btn bg-white text-indigo-900 ring-2 ring-indigo-400 hover:bg-indigo-50">保留</button>
                            </form>
                            <form method="POST" action="{{ route('staff.absent', $reservation) }}"
                                onsubmit="return confirm('{{ $reservation->id }}番を不在にします。よろしいですか？');">
                                @csrf
                                <button type="submit" class="btn btn-danger">不在</button>
                            </form>
                        </div>
                        @include('staff._members')
                    </div>
                @empty
                    <p class="mt-2 text-sm text-slate-600">呼び出し中のお客様はいません。</p>
                @endforelse

                {{-- 保留ボタンの説明。ほかのゲームをプレイ中の人は飛ばすので、そのゲームの「退店」の押し忘れに注意してもらう --}}
                @if ($lane['calling']->isNotEmpty())
                    <p class="mt-3 text-xs text-slate-600">
                        「保留」…お客様がほかのゲームを続けたいときなどに。順番待ちの最優先に戻ります。<br>
                        <span class="font-bold text-amber-900">⚠ 保留中のお客様がほかのゲームをプレイ中のあいだは、飛ばして次の方を呼び出します。そのゲームの「退店」を押し忘れると、呼び出されないままになるので注意してください。</span>
                    </p>
                @endif

                {{-- まだ来ていないお客様がいるときは、押しまちがいを防ぐために確認を出す --}}
                <form method="POST" action="{{ route('staff.call', $game->value) }}" class="mt-3"
                    @if ($lane['calling']->isNotEmpty())
                        onsubmit="return confirm('まだ来ていないお客様がいます。次の方も呼び出しますか？');"
                    @endif>
                    @csrf
                    <button type="submit" class="btn btn-primary w-full" @disabled(! $lane['canCall'])>次のお客様を呼び出す</button>
                </form>
                @if ($lane['blockedReason'])
                    {{-- ボタンが押せない理由 --}}
                    <p class="mt-2 text-center text-sm font-bold text-slate-600">{{ $lane['blockedReason'] }}</p>
                @endif
            </div>

            {{-- 到着済み（呼び出されて来店したが、満台だったお客様。30分の期限は止まっている） --}}
            @if ($lane['arrived']->isNotEmpty())
                <div class="rounded-lg bg-sky-50 p-4 ring-1 ring-sky-200">
                    <h3 class="text-sm font-bold text-sky-900">到着済み（台が空くのを待っています）</h3>
                    <p class="mt-1 text-xs text-slate-600">台が空いたら、上のお客様から順に「入店させる」を押してください。次の呼び出しより先にご案内します。</p>

                    @foreach ($lane['arrived'] as $reservation)
                        <div class="mt-3 rounded-lg bg-white p-3 ring-1 ring-sky-200">
                            <p>
                                <span class="text-2xl font-black tabular-nums">{{ $reservation->id }}</span>番
                                <span class="ml-1 font-bold">グループ</span>
                                <span class="text-sm text-slate-600">（{{ $reservation->party_size }}名）</span>
                                <span class="block text-sm text-slate-600">
                                    {{ $reservation->arrived_at->format('H:i') }} 到着・待ち
                                    <span class="font-bold tabular-nums text-slate-900" data-since="{{ $reservation->arrived_at->getTimestampMs() }}"></span>
                                </span>
                            </p>
                            @if ($busy = $lane['blockedByPlay'][$reservation->id] ?? null)
                                <p class="mt-1 text-sm font-bold text-amber-900">⚠ {{ $busy }}をプレイ中のため、{{ $busy }}の「退店」まで入店できません。</p>
                            @endif
                            @include('staff._members')
                            <div class="mt-2 flex gap-2">
                                {{-- 上から「空いている台の数」だけ押せる --}}
                                <form method="POST" action="{{ route('staff.enter', $reservation) }}" class="flex-1">
                                    @csrf
                                    <button type="submit" class="btn btn-checkout w-full" @disabled($loop->index >= $lane['free'])>入店させる</button>
                                </form>
                                <form method="POST" action="{{ route('staff.absent', $reservation) }}"
                                    onsubmit="return confirm('{{ $reservation->id }}番を不在にします。よろしいですか？');">
                                    @csrf
                                    <button type="submit" class="btn btn-danger">不在</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            {{-- プレイ中（プレイが終わったら「退店」を押す） --}}
            <div class="rounded-lg bg-emerald-50 p-4 ring-1 ring-emerald-200">
                <h3 class="text-sm font-bold text-emerald-900">プレイ中</h3>
                <p class="mt-1 text-xs text-slate-600">プレイが終わったら「退店」を押してください。台が空いて、次のお客様を呼び出せます。</p>

                @forelse ($lane['playing'] as $reservation)
                    {{-- scroll-mt：上の「台ごとの状況」から飛んできたとき、カードの上が画面の端に隠れないようにする --}}
                    <div id="playing-{{ $reservation->id }}" class="mt-3 flex scroll-mt-24 flex-wrap items-center justify-between gap-3 rounded-lg bg-white p-3 ring-1 ring-emerald-200 target:ring-4 target:ring-emerald-400">
                        <div class="min-w-0">
                            {{-- どの台で遊んでいるか。整理番号より先に、大きく出す --}}
                            @if ($reservation->table_no !== null && $reservation->table_no <= $lane['tables'])
                                <span class="mr-2 inline-block rounded-lg bg-emerald-600 px-2.5 py-0.5 align-baseline text-2xl font-black text-white">{{ $reservation->tableLabel() }}</span>
                            @else
                                <span class="mr-2 inline-block rounded-lg bg-amber-50 px-2.5 py-0.5 align-baseline text-base font-black text-amber-900 ring-2 ring-amber-300">台が未設定</span>
                            @endif
                            <span class="text-2xl font-black tabular-nums">{{ $reservation->id }}</span>番
                            <span class="ml-1 font-bold">グループ</span>
                            <span class="text-sm text-slate-600">（{{ $reservation->party_size }}名）</span>
                            <span class="block text-sm text-slate-600">
                                {{ $reservation->checked_in_at->format('H:i') }} 入店・経過
                                <span class="font-bold tabular-nums text-slate-900" data-since="{{ $reservation->checked_in_at->getTimestampMs() }}"></span>
                            </span>
                            {{-- 1回のプレイ時間が決まっているゲーム（ミニゲーム）だけ。過ぎたら赤字で知らせる（自動では退店にしない） --}}
                            @if ($endsAt = $reservation->playEndsAt())
                                <span @class(['block text-sm', 'font-bold text-rose-700' => $endsAt->isPast(), 'text-slate-600' => ! $endsAt->isPast()])>
                                    {{ $endsAt->format('H:i') }} 終了予定@if ($endsAt->isPast())（時間を過ぎています）@endif
                                </span>
                            @endif
                            @if ($reservation->entry_fee !== null)
                                <span class="block text-sm text-slate-600">料金 {{ number_format($reservation->entry_fee) }}円</span>
                            @endif
                            {{-- ほかのゲームの整理券を保留している組。「退店」を押すまで、保留した整理券は呼び出されない --}}
                            @if ($holding = $lane['holdingOthers'][$reservation->id] ?? null)
                                <span class="mt-1 block rounded-lg bg-amber-50 px-2.5 py-1.5 text-sm font-bold text-amber-900 ring-1 ring-amber-300">
                                    ⚠ {{ implode('・', $holding) }}のお客様です。プレイが終わったら、必ず「退店」を押してください（押すまで、保留した整理券は呼び出されません）。
                                </span>
                            @endif
                            {{-- 延長した組（ダーツ。1組1回まで）。追加料金を受け取ったか確認できるように、金額も出す --}}
                            @if ($reservation->extended_at)
                                <span class="mt-1 inline-block rounded-lg bg-amber-50 px-2.5 py-0.5 text-sm font-bold text-amber-900 ring-1 ring-amber-300">
                                    {{ $reservation->extended_at->format('H:i') }} 延長済み・追加料金 {{ number_format($reservation->extension_fee) }}円
                                </span>
                            @endif
                        </div>
                        <div class="flex gap-2">
                            {{-- 延長（延長できるゲームで、まだ延長していない組だけ）。押す前に、追加料金を受け取る --}}
                            @if (! $reservation->extended_at && ($fee = $reservation->extensionFeeQuote()))
                                <form method="POST" action="{{ route('staff.extend', $reservation) }}"
                                    onsubmit="return confirm(@js("{$reservation->id}番を1ゲーム延長します。追加料金は {$fee}円（{$reservation->party_size}名 × {$reservation->game_type->extensionFeePerPerson()}円）です。お客様から集金しましたか？"));">
                                    @csrf
                                    <button type="submit" class="btn bg-white text-amber-900 ring-2 ring-amber-400 hover:bg-amber-50">延長 +{{ number_format($fee) }}円</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('staff.checkout', $reservation) }}"
                                onsubmit="return confirm('{{ $reservation->id }}番を退店にします（組の全員）。よろしいですか？');">
                                @csrf
                                <button type="submit" class="btn btn-checkout">退店</button>
                            </form>
                        </div>
                        {{-- 台を変える（自動で決まった台とちがう台に案内したとき）。ほかの組がいる台を選ぶと、2組の台を入れ替える --}}
                        @if ($lane['tables'] > 1 || $reservation->table_no !== 1)
                            <form method="POST" action="{{ route('staff.table', $reservation) }}" class="flex w-full flex-wrap items-center gap-2"
                                onsubmit="const o = this.table_no.selectedOptions[0]; return confirm(o.dataset.confirm);">
                                @csrf
                                <label class="text-sm font-bold text-slate-600" for="table-{{ $reservation->id }}">ちがう台にいるとき</label>
                                <select id="table-{{ $reservation->id }}" name="table_no" class="min-h-11 w-auto shrink-0 rounded-lg bg-white px-3 text-base font-bold ring-1 ring-slate-300">
                                    @foreach ($lane['tableMap'] as $no => $atTable)
                                        @php
                                            $swap = $atTable && $atTable->isNot($reservation);
                                            $confirm = $swap
                                                ? "{$reservation->id}番を台{$no}にします。台{$no}の{$atTable->id}番は".($reservation->tableLabel() ?? '台が未設定').'になります（入れ替え）。よろしいですか？'
                                                : "{$reservation->id}番を台{$no}にします。よろしいですか？";
                                        @endphp
                                        <option value="{{ $no }}" data-confirm="{{ $confirm }}" @selected($reservation->table_no === $no)>
                                            台{{ $no }}{{ $swap ? "（{$atTable->id}番と入れ替え）" : '' }}
                                        </option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn shrink-0 whitespace-nowrap bg-white text-emerald-900 ring-2 ring-emerald-400 hover:bg-emerald-50">台を変える</button>
                            </form>
                        @endif
                        @include('staff._members')
                    </div>
                @empty
                    <p class="mt-2 text-sm text-slate-600">プレイ中のお客様はいません。</p>
                @endforelse
            </div>

            {{-- 順番待ち（1組ごとにカードで出す。上から順に呼び出される） --}}
            <div>
                <h3 class="mb-2 flex items-baseline justify-between gap-3 text-sm font-bold text-slate-700">
                    <span class="shrink-0 whitespace-nowrap">順番待ち</span>
                    <span class="text-right text-xs font-normal text-slate-500">上から順に呼び出されます（保留中のお客様が最優先）</span>
                </h3>

                <ol class="space-y-2">
                    @forelse ($lane['waiting'] as $reservation)
                        @php
                            // 次に「次のお客様を呼び出す」で呼ばれる組（保留中でほかのゲームをプレイ中の組は飛ばす）
                            $isNext = $reservation->id === $lane['nextId'];
                            $playingElsewhere = $lane['playingElsewhere'][$reservation->id] ?? null;
                        @endphp
                        <li @class([
                            'flex flex-wrap items-center gap-3 rounded-lg p-3 ring-1',
                            // 次に呼び出される組だけ色を変える
                            'bg-indigo-50 ring-2 ring-indigo-400' => $isNext,
                            'bg-white ring-slate-200' => ! $isNext,
                        ])>
                            {{-- 何番目に呼ばれるか --}}
                            <span @class([
                                'flex h-11 w-11 shrink-0 flex-col items-center justify-center rounded-full text-center leading-none',
                                'bg-indigo-600 text-indigo-950' => $isNext,
                                'bg-slate-100 text-slate-700' => ! $isNext,
                            ])>
                                @if ($isNext)
                                    <span class="text-sm font-black">次</span>
                                @elseif ($playingElsewhere)
                                    {{-- ほかのゲームが終わるまで飛ばされる（順番の数字は出さない） --}}
                                    <span class="text-xs font-black">保留</span>
                                @else
                                    <span class="text-base font-black tabular-nums">{{ $loop->iteration }}</span>
                                    <span class="text-[0.625rem] font-bold">番目</span>
                                @endif
                            </span>

                            <div class="min-w-0 flex-1">
                                <span class="block truncate">
                                    <span class="text-2xl font-black tabular-nums">{{ $reservation->id }}</span><span class="font-bold">番</span>
                                    <span class="ml-1 font-bold">グループ</span>
                                </span>
                                <span class="block text-sm text-slate-600">{{ $reservation->party_size }}名・{{ $reservation->created_at->format('H:i') }} 受付</span>
                            </div>

                            <p class="shrink-0 text-right text-xs text-slate-600">
                                待ち時間
                                <span class="block text-base font-bold tabular-nums text-slate-900" data-since="{{ $reservation->created_at->getTimestampMs() }}"></span>
                            </p>

                            {{-- 保留中（呼び出したが、お客様の都合で待ってもらっている組）。順番待ちの最優先。
                                 狭い列でも折り返して読みにくくならないように、行の幅いっぱいの帯にして、言葉ごとに改行させない --}}
                            @if ($reservation->held_at)
                                <div class="flex w-full items-center gap-3 rounded-lg bg-indigo-50 px-3 py-2 ring-1 ring-indigo-300">
                                    <div class="min-w-0 flex-1">
                                        <p class="flex flex-wrap items-baseline gap-x-3">
                                            <span class="whitespace-nowrap font-black text-indigo-900">保留中・最優先</span>
                                            <span class="whitespace-nowrap text-sm text-slate-700">{{ $reservation->held_at->format('H:i') }}に保留</span>
                                        </p>
                                        @if ($playingElsewhere)
                                            <p class="text-sm font-bold text-slate-700">{{ $playingElsewhere }}のプレイ中は、飛ばして次の方を呼び出します</p>
                                        @endif
                                    </div>
                                    {{-- 保留したまま帰ってしまったときのために、保留中の組は不在にできる --}}
                                    <form method="POST" action="{{ route('staff.absent', $reservation) }}" class="shrink-0"
                                        onsubmit="return confirm('{{ $reservation->id }}番（保留中）を不在にします。よろしいですか？');">
                                        @csrf
                                        <button type="submit" class="btn btn-danger">不在</button>
                                    </form>
                                </div>
                            @endif

                            @include('staff._members')
                        </li>
                    @empty
                        <li class="rounded-lg bg-slate-50 p-3 text-sm text-slate-500 ring-1 ring-slate-200">順番待ちのお客様はいません。</li>
                    @endforelse
                </ol>
            </div>
        </section>
    @endforeach
</div>
    </div>
@endforeach
</div>
