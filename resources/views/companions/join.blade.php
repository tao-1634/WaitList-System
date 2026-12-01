@extends('layouts.app')

@section('title', '同行者として参加')

{{--
    同行者用QRコードを読んだ人が開く画面。
    この画面を開いただけでは何も変わらない。「同行者として参加する」を押したときに、はじめて参加になる。
--}}
@section('content')
    <section class="dashboard-content max-w-xl" aria-labelledby="join-title">
        <div class="dashboard-heading">
            <p class="eyebrow">JOIN THE PARTY <span>／</span> 2-4B</p>
            <h1 id="join-title">同行者として参加</h1>
            <p>代表の方の整理券に、同じ組のメンバーとして参加します。</p>
        </div>

        @include('partials.guest-nav')

        <section class="dashboard-card" aria-labelledby="join-ticket-title">
            <div class="dashboard-card-heading">
                <p class="eyebrow">PARTY TICKET</p>
                <h2 id="join-ticket-title">参加する組</h2>
            </div>

            @if ($reservation)
                <div class="queue-number-card">
                    <span>整理番号</span>
                    <strong class="tabular-nums">{{ $reservation->id }}</strong>
                    <span class="ticket-game">{{ $reservation->game_type->label() }}・{{ $reservation->party_size }}名</span>
                    <span class="ticket-game">代表の方：<span class="font-bold text-slate-900">{{ $reservation->user->nickname }}様</span></span>
                </div>
            @endif

            @if ($blockedReason)
                <p class="ticket-status-message text-sm font-bold text-rose-700">{{ $blockedReason }}</p>
                <a href="{{ route('dashboard') }}" class="secondary-button dashboard-action">マイページへ</a>
            @else
                <p class="mt-5 text-sm font-bold text-slate-700">同行者として参加すると:</p>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-slate-600">
                    <li>代表の方の整理番号と呼び出しが、あなたのマイページにも表示されます。</li>
                    <li>入店は、あなたの会員証QRでも、代表の方の会員証QRでも照合できます。</li>
                    <li>あなたは整理券を受け取れなくなります（組の整理券で入店するため）。</li>
                    <li>ダーツのスコアは、あなたのアカウントに記録されます。</li>
                </ul>

                <form method="POST" action="{{ route('companions.store', $token) }}" class="mt-5">
                    @csrf
                    <button type="submit" class="primary-button">同行者として参加する <span aria-hidden="true">→</span></button>
                </form>
                <a href="{{ route('dashboard') }}" class="secondary-button dashboard-action">参加しない</a>
            @endif
        </section>
    </section>
@endsection
