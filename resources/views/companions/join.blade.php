@extends('layouts.app')

@section('title', '同行者として参加')

{{--
    同行者用QRコードを読んだ人が開く画面。
    この画面を開いただけでは何も変わらない。「同行者として参加する」を押したときに、はじめて参加になる。
--}}
@section('content')
    <div class="mx-auto max-w-md space-y-5">
        @include('partials.guest-nav')

        <section class="card">
            <h1 class="text-xl font-bold">同行者として参加</h1>

            @if ($reservation)
                <dl class="mt-4 grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-lg bg-slate-50 py-2 ring-1 ring-slate-200">
                        <dt class="text-xs text-slate-500">代表の方</dt>
                        <dd class="truncate px-1 font-bold">{{ $reservation->user->nickname }}様</dd>
                    </div>
                    <div class="rounded-lg bg-slate-50 py-2 ring-1 ring-slate-200">
                        <dt class="text-xs text-slate-500">整理番号</dt>
                        <dd class="text-xl font-black tabular-nums">{{ $reservation->id }}</dd>
                    </div>
                    <div class="rounded-lg bg-slate-50 py-2 ring-1 ring-slate-200">
                        <dt class="text-xs text-slate-500">ゲーム</dt>
                        <dd class="font-bold">{{ $reservation->game_type->label() }}・{{ $reservation->party_size }}名</dd>
                    </div>
                </dl>
            @endif

            @if ($blockedReason)
                <p class="mt-4 font-bold text-rose-700">{{ $blockedReason }}</p>
                <a href="{{ route('dashboard') }}" class="btn btn-quiet mt-4 w-full">マイページへ</a>
            @else
                <p class="mt-4 text-sm font-bold text-slate-700">同行者として参加すると:</p>
                <ul class="mt-1 list-disc space-y-1 pl-5 text-sm text-slate-600">
                    <li>代表の方の整理番号と呼び出しが、あなたのマイページにも表示されます。</li>
                    <li>入店は、あなたの会員証QRでも、代表の方の会員証QRでも照合できます。</li>
                    <li>あなたは整理券を受け取れなくなります（組の整理券で入店するため）。</li>
                    <li>ダーツのスコアは、あなたのアカウントに記録されます。</li>
                </ul>

                <form method="POST" action="{{ route('companions.store', $token) }}" class="mt-5">
                    @csrf
                    <button type="submit" class="btn btn-primary w-full">同行者として参加する</button>
                </form>
                <a href="{{ route('dashboard') }}" class="btn btn-quiet mt-3 w-full">参加しない</a>
            @endif
        </section>
    </div>
@endsection
