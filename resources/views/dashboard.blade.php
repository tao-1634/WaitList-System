@extends('layouts.app')

@section('title', 'マイページ')

@php
    use App\Enums\ReservationStatus;
@endphp

@section('content')
    <div id="dashboard" class="mx-auto max-w-md space-y-5"
        data-status-url="{{ route('dashboard.status') }}"
        data-status="{{ $reservation?->status->value }}"
        data-interval="{{ config('ticket.poll_interval_seconds') }}">

        {{-- ---- 整理券を持っているとき（いちばん大事なので、いちばん上に出す） ---- --}}
        @if ($reservation)
            <section class="card text-center">
                <p class="text-sm font-bold text-slate-500">
                    {{ $reservation->game_type->label() }}・{{ $reservation->party_size }}名
                </p>
                <p class="mt-1 text-sm text-slate-500">整理番号</p>
                <p class="text-7xl font-black tabular-nums tracking-tight">{{ $reservation->id }}</p>

                @switch($reservation->status)
                    @case(ReservationStatus::Reserved)
                        <p class="mt-4 text-lg font-bold">
                            待ち組数
                            <span id="waiting-ahead" class="mx-1 text-4xl font-black tabular-nums text-indigo-700">{{ $waitingAhead }}</span>
                            組
                        </p>
                        <p class="mt-1 text-sm text-slate-500">順番が来たら、この画面でお知らせします。</p>
                        @break

                    @case(ReservationStatus::Calling)
                        <div class="mt-4 rounded-xl bg-amber-100 px-4 py-4 ring-2 ring-amber-400">
                            <p class="text-xl font-black text-amber-900">お呼び出し中です</p>
                            <p class="mt-1 text-3xl font-black tabular-nums text-amber-900"
                                data-deadline="{{ $reservation->callDeadline()->getTimestampMs() }}"></p>
                            <p class="mt-1 text-sm font-bold text-amber-900">以内にお店までお越しください。</p>
                        </div>
                        @break

                    @case(ReservationStatus::Entering)
                        <p class="mt-4 rounded-xl bg-emerald-100 px-4 py-4 text-xl font-black text-emerald-900">プレイ中です。お楽しみください！</p>
                        @break
                @endswitch

                @if ($reservation->status !== ReservationStatus::Entering)
                    <form method="POST" action="{{ route('reservations.cancel') }}" class="mt-4"
                        onsubmit="return confirm('整理券を取り消します。よろしいですか？');">
                        @csrf
                        <button type="submit" class="btn btn-danger w-full">整理券を取り消す</button>
                    </form>
                @endif
            </section>
        @endif

        {{-- 会員証QR。整理券を持っているあいだは、呼ばれたらすぐ見せられるように上に出す。 --}}
        @if ($reservation)
            @include('partials.member-qr')
        @endif

        {{-- ---- ダーツのランキング ---- --}}
        <section class="card">
            <h2 class="text-xl font-bold">ダーツ ランキング</h2>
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

        {{-- ---- 整理券を持っていないとき：発行フォーム ---- --}}
        @unless ($reservation)
            @if ($last)
                <section class="card">
                    <p class="text-sm text-slate-500">前回の整理券（{{ $last->id }}番・{{ $last->game_type->label() }}）</p>
                    <p class="mt-1 text-lg font-bold">
                        @switch($last->status)
                            @case(ReservationStatus::Leaving)
                                ご利用ありがとうございました。
                                @break
                            @case(ReservationStatus::Absence)
                                お呼び出しから{{ config('ticket.call_timeout_minutes') }}分が過ぎたため、取り消されました。
                                @break
                            @default
                                取り消しました。
                        @endswitch
                    </p>
                </section>
            @endif

            <section class="card">
                <h2 class="mb-1 text-xl font-bold">整理券を受け取る</h2>
                <p class="mb-4 text-sm text-slate-500">1組につき、代表の方1人が受け取ってください。</p>

                @if ($isOpen)
                    <form method="POST" action="{{ route('reservations.store') }}" class="space-y-5">
                        @csrf
                        @include('partials.ticket-fields')
                        <button type="submit" class="btn btn-primary w-full">整理券を受け取る</button>
                    </form>
                @else
                    <p class="font-bold text-rose-700">ただいま受付時間外です。</p>
                    @if ($receptionLabels)
                        <p class="mt-2 text-sm text-slate-600">受付時間：{{ implode(' ／ ', $receptionLabels) }}</p>
                    @endif
                @endif
            </section>

            {{-- 整理券を持っていないときは、会員証QRはいちばん下 --}}
            @include('partials.member-qr')
        @endunless
    </div>
@endsection
