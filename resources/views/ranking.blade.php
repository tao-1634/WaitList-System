@extends('layouts.app')

@section('title', 'ダーツ ランキング')

@php
    use App\Enums\ReservationStatus;
@endphp

@section('content')
    {{--
        id="dashboard" と data-* は resources/js/dashboard.js が使う。
        ランキングを見ているあいだも数秒おきに整理券の状態を確認して、
        呼び出されたらページを読み直し、下の「お呼び出し済みです」を出す。
    --}}
    <section id="dashboard" class="dashboard-content max-w-2xl"
        data-status-url="{{ route('dashboard.status') }}"
        data-state="{{ $stateKey }}"
        data-interval="{{ config('ticket.poll_interval_seconds') }}"
        aria-labelledby="ranking-title">

        <div class="dashboard-heading">
            <h1 id="ranking-title">ダーツ ランキング</h1>
            <p>PPD（1投あたりの点数）＝ 獲得した合計点数 ÷ 投げた本数。{{ \App\Enums\DartsGame::rankingNote() }}、自己ベストの高い順です。@if (config('ticket.ranking_daily', true))<br>ランキングは日ごと。今日の記録だけで順位を付けています。@endif</p>
        </div>

        @include('partials.guest-nav')

        @if ($reservation?->status === ReservationStatus::Calling)
            <a href="{{ route('dashboard') }}" class="mb-[18px] block rounded-lg bg-rose-600 px-4 py-4 text-center text-white ring-2 ring-rose-700">
                <span class="block text-xl font-black">お呼び出し済みです</span>
                <span class="mt-1 block text-sm font-bold">ここを押して、マイページの会員証QRをスタッフに見せてください。</span>
            </a>
        @endif

        <div class="space-y-[18px]">
            {{-- 自分の成績 --}}
            <section class="dashboard-card" aria-labelledby="my-result-title">
                <div class="dashboard-card-heading">
                    <p class="eyebrow">YOUR BEST</p>
                    <h2 id="my-result-title">あなたの成績</h2>
                </div>

                @if ($myEntry)
                    <div class="queue-number-card">
                        <span>順位</span>
                        <strong class="tabular-nums">{{ $myEntry['rank'] }}<span class="ml-1 text-base tracking-normal">位</span></strong>
                        <span class="ticket-game">参加 {{ $total }}人中</span>
                        <span class="ticket-game">
                            自己ベスト PPD <span class="text-base font-black tabular-nums text-slate-900">{{ number_format($myEntry['best']->ppd, 2) }}</span>
                        </span>
                        <span class="ticket-game">
                            {{ $myEntry['best']->game->label() }}・{{ $myEntry['best']->points_scored }}点 ÷ {{ $myEntry['best']->darts_thrown }}本・プレイ{{ $myEntry['plays'] }}回
                        </span>
                    </div>
                @else
                    <p class="ticket-status-message">
                        まだ記録がありません。ダーツをプレイしたあと、スタッフに会員証QRを見せると記録されます。
                    </p>
                @endif
            </section>

            {{-- 上位 --}}
            <section class="dashboard-card" aria-labelledby="top-title">
                <div class="dashboard-card-heading">
                    <p class="eyebrow">TOP PLAYERS</p>
                    <h2 id="top-title">ランキング</h2>
                </div>

                @if ($ranking->isEmpty())
                    <p class="ticket-status-message">まだ誰の記録もありません。最初の1人になりましょう！</p>
                @else
                    <ol class="mt-4 divide-y divide-slate-200">
                        @foreach ($ranking as $entry)
                            @php $isMe = $entry['user']->is($user); @endphp
                            <li @class(['flex items-center gap-3 py-3', 'rounded-lg bg-indigo-50 px-2 font-bold' => $isMe])>
                                {{-- 1〜3位はメダルの色 --}}
                                <span @class([
                                    'flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm font-black tabular-nums',
                                    'bg-amber-400 text-[#1c2233]' => $entry['rank'] === 1,
                                    'bg-[#c9cfde] text-[#1c2233]' => $entry['rank'] === 2,
                                    'bg-orange-300 text-[#1c2233]' => $entry['rank'] === 3,
                                    'bg-slate-100 text-slate-700' => $entry['rank'] > 3 && ! $isMe,
                                    // 自分の行は背景に色が付くので、順位の丸は白にして見えるようにする
                                    'bg-white text-slate-700 ring-1 ring-indigo-200' => $entry['rank'] > 3 && $isMe,
                                ])>{{ $entry['rank'] }}</span>
                                <span class="min-w-0 flex-1 truncate">
                                    {{ $entry['user']->nickname }}
                                    @if ($isMe)<span class="ml-1 text-xs text-indigo-700">（あなた）</span>@endif
                                </span>
                                <span class="text-xs text-slate-500">{{ $entry['best']->game->label() }}</span>
                                <span class="w-16 text-right text-lg font-black tabular-nums text-indigo-700">{{ number_format($entry['best']->ppd, 2) }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>
    </section>
@endsection
