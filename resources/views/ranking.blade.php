@extends('layouts.app')

@section('title', 'ダーツ ランキング')

@php
    use App\Enums\ReservationStatus;
@endphp

@section('content')
    {{--
        id="dashboard" と data-* は resources/js/dashboard.js が使う。
        ランキングを見ているあいだも数秒おきに整理券の状態を確認して、
        呼び出されたらページを読み直し、下の「お呼び出し中です」を出す。
    --}}
    <div id="dashboard" class="mx-auto max-w-md space-y-5"
        data-status-url="{{ route('dashboard.status') }}"
        data-status="{{ $reservation?->status->value }}"
        data-interval="{{ config('ticket.poll_interval_seconds') }}">

        @include('partials.guest-nav')

        @if ($reservation?->status === ReservationStatus::Calling)
            <a href="{{ route('dashboard') }}" class="block rounded-xl bg-amber-100 px-4 py-4 text-center ring-2 ring-amber-400">
                <span class="block text-xl font-black text-amber-900">お呼び出し中です</span>
                <span class="mt-1 block text-sm font-bold text-amber-900">ここを押して、マイページの会員証QRをスタッフに見せてください。</span>
            </a>
        @endif

        <section class="card">
            <h1 class="text-xl font-bold">ダーツ ランキング</h1>
            <p class="mt-1 text-xs text-slate-500">
                PPD（1投あたりの点数）＝ 獲得した合計点数 ÷ 投げた本数。301・501共通で、自己ベストの高い順です。
            </p>

            {{-- 自分の成績 --}}
            <div class="mt-4 rounded-xl bg-indigo-50 px-4 py-3 ring-1 ring-indigo-200">
                @if ($myEntry)
                    <p class="text-sm font-bold text-indigo-900">あなたの成績</p>
                    <p class="mt-1 flex items-baseline justify-between gap-3">
                        <span class="text-3xl font-black tabular-nums text-indigo-900">{{ $myEntry['rank'] }}<span class="text-base">位</span></span>
                        <span class="text-right">
                            <span class="text-xs text-slate-600">自己ベスト PPD</span>
                            <span class="ml-1 text-2xl font-black tabular-nums">{{ number_format($myEntry['best']->ppd, 2) }}</span>
                            <span class="block text-xs text-slate-600">
                                {{ $myEntry['best']->game->label() }}・{{ $myEntry['best']->points_scored }}点 ÷ {{ $myEntry['best']->darts_thrown }}本・プレイ{{ $myEntry['plays'] }}回
                            </span>
                        </span>
                    </p>
                @else
                    <p class="text-sm text-indigo-900">
                        まだ記録がありません。ダーツをプレイしたあと、スタッフに会員証QRを見せると記録されます。
                    </p>
                @endif
            </div>

            {{-- 上位 --}}
            @if ($ranking->isEmpty())
                <p class="mt-4 text-sm text-slate-500">まだ誰の記録もありません。最初の1人になりましょう！</p>
            @else
                <ol class="mt-4 divide-y divide-slate-200">
                    @foreach ($ranking as $entry)
                        @php $isMe = $entry['user']->is($user); @endphp
                        <li @class(['flex items-center gap-3 py-2', 'rounded-lg bg-indigo-50 px-2 font-bold' => $isMe])>
                            <span @class([
                                'flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm font-black tabular-nums',
                                'bg-amber-400 text-amber-950' => $entry['rank'] === 1,
                                'bg-slate-300 text-slate-900' => $entry['rank'] === 2,
                                'bg-orange-300 text-orange-950' => $entry['rank'] === 3,
                                'bg-slate-100 text-slate-700' => $entry['rank'] > 3,
                            ])>{{ $entry['rank'] }}</span>
                            <span class="min-w-0 flex-1 truncate">
                                {{ $entry['user']->nickname }}
                                @if ($isMe)<span class="ml-1 text-xs text-indigo-700">（あなた）</span>@endif
                            </span>
                            <span class="text-xs text-slate-500">{{ $entry['best']->game->label() }}</span>
                            <span class="w-16 text-right text-lg font-black tabular-nums">{{ number_format($entry['best']->ppd, 2) }}</span>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    </div>
@endsection
