@extends('layouts.app')

@section('title', '整理券を受け取る')

{{--
    整理券を受け取る画面。マイページの「整理券を受け取る」ボタンから来る。
    ここで「この内容で受け取る」を押したときに、はじめて整理券が発行される（2段階）。
--}}
@section('content')
    <div class="dashboard-content max-w-xl">
        @include('partials.guest-nav')

        <section class="dashboard-card" aria-labelledby="reserve-title">
            <div class="dashboard-card-heading">
                <p class="eyebrow">TICKET RESERVATION</p>
                <h1 id="reserve-title" class="text-[19px] font-bold tracking-wide">整理券を受け取る</h1>
                <p>
                    1組につき、<span class="font-bold text-slate-900">代表の方1人</span>が受け取ってください。
                    同じ組の方は、整理券を受け取らずにお待ちください。
                </p>
            </div>

            @if ($isOpen)
                <form method="POST" action="{{ route('reservations.store') }}" class="mt-5 space-y-5">
                    @csrf
                    @include('partials.ticket-fields')
                    <button type="submit" class="primary-button">この内容で整理券を受け取る <span aria-hidden="true">→</span></button>
                </form>
            @else
                <p class="mt-4 font-bold text-rose-700">ただいま受付時間外です。</p>
                @if ($receptionLabels)
                    <p class="mt-2 text-sm text-slate-600">受付時間：{{ implode(' ／ ', $receptionLabels) }}</p>
                @endif
            @endif

            {{-- まちがえて来たときに、何も発行せずに引き返せる --}}
            <a href="{{ route('dashboard') }}" class="btn btn-quiet mt-3 w-full">戻る</a>
        </section>
    </div>
@endsection
