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

        @if ($reservation)
            {{-- ---- 整理券を持っているとき ---- --}}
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
            </section>

            @if ($reservation->status !== ReservationStatus::Entering)
                <section class="card text-center">
                    <h2 class="text-base font-bold">会員証QRコード</h2>
                    <p class="mt-1 text-sm text-slate-500">呼ばれたら、お店でこのQRを見せてください。</p>
                    <div class="mx-auto mt-3 w-60 max-w-full [&>svg]:h-auto [&>svg]:w-full">
                        {{-- ライブラリが作ったSVG。中身はランダムな文字列だけなので、そのまま出力してよい。 --}}
                        {!! $qrSvg !!}
                    </div>
                </section>

                <form method="POST" action="{{ route('reservations.cancel') }}"
                    onsubmit="return confirm('整理券を取り消します。よろしいですか？');">
                    @csrf
                    <button type="submit" class="btn btn-danger w-full">整理券を取り消す</button>
                </form>
            @endif
        @else
            {{-- ---- 整理券を持っていないとき ---- --}}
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
                <h1 class="mb-4 text-xl font-bold">整理券を受け取る</h1>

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
        @endif
    </div>
@endsection
