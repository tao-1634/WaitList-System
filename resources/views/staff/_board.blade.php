{{-- 待機列の本体。ゲームごとに「呼び出し中」「プレイ中」「順番待ち」を並べる。 --}}
<div class="grid gap-5 md:grid-cols-2">
    @foreach ($board as $lane)
        @php
            $game = $lane['game'];
            $calling = $lane['calling'];
        @endphp

        <section class="card space-y-5">
            <header>
                <h2 class="text-xl font-bold">{{ $game->label() }}</h2>
                {{-- 台の使われ方。「プレイ中＋呼び出し中＋空き＝台数」になる。 --}}
                <dl class="mt-2 grid grid-cols-4 gap-2 text-center text-sm">
                    <div class="rounded-lg bg-emerald-50 py-2 ring-1 ring-emerald-200">
                        <dt class="text-xs text-slate-600">プレイ中</dt>
                        <dd class="text-xl font-black tabular-nums">{{ $lane['playing']->count() }}<span class="text-sm font-bold text-slate-500"> / {{ $lane['tables'] }}台</span></dd>
                    </div>
                    <div class="rounded-lg bg-amber-50 py-2 ring-1 ring-amber-200">
                        <dt class="text-xs text-slate-600">呼び出し中</dt>
                        <dd class="text-xl font-black tabular-nums">{{ $calling ? 1 : 0 }}</dd>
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
            </header>

            {{-- 呼び出し --}}
            <div class="rounded-xl bg-amber-50 p-4 ring-1 ring-amber-200">
                <h3 class="text-sm font-bold text-amber-900">呼び出し中</h3>

                @if ($calling)
                    <div class="mt-2 flex items-center justify-between gap-3">
                        <p class="text-lg font-bold">
                            <span class="text-3xl font-black tabular-nums">{{ $calling->id }}</span>番
                            <span class="ml-1">{{ $calling->user->nickname }}様</span>
                            <span class="text-sm text-slate-600">（{{ $calling->party_size }}名）</span>
                        </p>
                        <p class="text-right text-sm text-slate-600">
                            経過 <span class="text-xl font-bold tabular-nums text-slate-900" data-since="{{ $calling->called_at->getTimestampMs() }}"></span>
                        </p>
                    </div>
                    <form method="POST" action="{{ route('staff.absent', $calling) }}" class="mt-3"
                        onsubmit="return confirm('{{ $calling->id }}番を不在にします。よろしいですか？');">
                        @csrf
                        <button type="submit" class="btn btn-danger w-full">不在にする</button>
                    </form>
                @else
                    <p class="mt-2 text-sm text-slate-600">呼び出し中のお客様はいません。</p>
                @endif

                <form method="POST" action="{{ route('staff.call', $game->value) }}" class="mt-3">
                    @csrf
                    <button type="submit" class="btn btn-primary w-full" @disabled(! $lane['canCall'])>次のお客様を呼び出す</button>
                </form>
                @if ($lane['blockedReason'])
                    {{-- ボタンが押せない理由 --}}
                    <p class="mt-2 text-center text-sm font-bold text-slate-600">{{ $lane['blockedReason'] }}</p>
                @endif
            </div>

            {{-- プレイ中（プレイが終わったら「退店」を押す） --}}
            <div class="rounded-xl bg-emerald-50 p-4 ring-1 ring-emerald-200">
                <h3 class="text-sm font-bold text-emerald-900">プレイ中</h3>
                <p class="mt-1 text-xs text-slate-600">プレイが終わったら「退店」を押してください。台が空いて、次のお客様を呼び出せます。</p>

                @forelse ($lane['playing'] as $reservation)
                    <div class="mt-3 flex items-center justify-between gap-3 rounded-lg bg-white p-3 ring-1 ring-emerald-200">
                        <p>
                            <span class="text-2xl font-black tabular-nums">{{ $reservation->id }}</span>番
                            <span class="ml-1 font-bold">{{ $reservation->user->nickname }}様</span>
                            <span class="text-sm text-slate-600">（{{ $reservation->party_size }}名）</span>
                            <span class="block text-sm text-slate-600">
                                {{ $reservation->checked_in_at->format('H:i') }} 入店・経過
                                <span class="font-bold tabular-nums text-slate-900" data-since="{{ $reservation->checked_in_at->getTimestampMs() }}"></span>
                            </span>
                        </p>
                        <form method="POST" action="{{ route('staff.checkout', $reservation) }}"
                            onsubmit="return confirm('{{ $reservation->id }}番を退店にします。よろしいですか？');">
                            @csrf
                            <button type="submit" class="btn btn-checkout">退店</button>
                        </form>
                    </div>
                @empty
                    <p class="mt-2 text-sm text-slate-600">プレイ中のお客様はいません。</p>
                @endforelse
            </div>

            {{-- 順番待ち --}}
            <div>
                <h3 class="mb-2 text-sm font-bold text-slate-700">順番待ち</h3>
                @forelse ($lane['waiting'] as $reservation)
                    <p class="border-t border-slate-200 py-2">
                        <span class="font-bold tabular-nums">{{ $reservation->id }}番</span>
                        {{ $reservation->user->nickname }}様（{{ $reservation->party_size }}名）
                        <span class="text-sm text-slate-500">{{ $reservation->created_at->format('H:i') }} 受付</span>
                    </p>
                @empty
                    <p class="text-sm text-slate-500">順番待ちのお客様はいません。</p>
                @endforelse
            </div>
        </section>
    @endforeach
</div>
