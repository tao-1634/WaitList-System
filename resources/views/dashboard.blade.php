@extends('layouts.app')

@section('title', 'マイページ')

@php
    use App\Enums\ReservationStatus;
@endphp

@section('content')
    <div class="mx-auto max-w-md">
        @include('partials.guest-nav')
    </div>

    <div id="dashboard" class="mx-auto max-w-md space-y-5"
        data-status-url="{{ route('dashboard.status') }}"
        data-status="{{ $ticket?->status->value }}"
        data-interval="{{ config('ticket.poll_interval_seconds') }}">

        @if ($ticket)
            {{-- ---- 整理券（いちばん大事なので、いちばん上に出す）。同行者には、組の整理券を出す ---- --}}
            <section class="card text-center">
                @if ($group)
                    <p class="inline-block rounded-full bg-indigo-100 px-3 py-1 text-xs font-bold text-indigo-800">同行者として参加中</p>
                    <p class="mt-2 text-sm font-bold text-slate-700">{{ $group->user->nickname }}様の組</p>
                @endif
                <p class="text-sm font-bold text-slate-500">
                    {{ $ticket->game_type->label() }}・{{ $ticket->party_size }}名
                </p>
                <p class="mt-1 text-sm text-slate-500">整理番号</p>
                <p class="text-7xl font-black tabular-nums tracking-tight">{{ $ticket->id }}</p>

                @include('partials.ticket-status', ['isCompanion' => (bool) $group])

                @if ($reservation)
                    {{-- 取り消せるのは、店に到着する前（順番待ち・呼び出し中）だけ。サーバー側の ReservationService::cancel でも同じ判定をしている --}}
                    @if (in_array($reservation->status, [ReservationStatus::Reserved, ReservationStatus::Calling], true))
                        <form method="POST" action="{{ route('reservations.cancel') }}" class="mt-4"
                            onsubmit="return confirm('整理券を取り消します。よろしいですか？');">
                            @csrf
                            <button type="submit" class="btn btn-danger w-full">整理券を取り消す</button>
                        </form>
                    @endif
                @else
                    <p class="mt-4 text-xs text-slate-500">入店のときは、代表の{{ $group->user->nickname }}様の会員証QRで照合します。</p>
                    {{-- まちがえて参加したときに抜けられる。プレイ中は抜けられない（サーバー側の ReservationService::leave でも同じ判定） --}}
                    @if ($group->status !== ReservationStatus::Entering)
                        <form method="POST" action="{{ route('companions.leave') }}" class="mt-4"
                            onsubmit="return confirm('この組から抜けます。よろしいですか？');">
                            @csrf
                            <button type="submit" class="btn btn-quiet w-full">この組から抜ける</button>
                        </form>
                    @endif
                @endif
            </section>

            {{-- 会員証QR。呼ばれたらすぐ見せられるように、整理券のすぐ下に出す --}}
            @include('partials.member-qr')

            {{-- ---- 同行者の登録（代表者で、2名以上の組のときだけ） ---- --}}
            @if ($reservation && $reservation->companionLimit() > 0)
                <section class="card">
                    <h2 class="text-xl font-bold">同行者の登録</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        同じ組の方に、下のQRコードをスマホのカメラで読み取ってもらってください。
                        登録した方のスマホにも、呼び出しが表示されます。ダーツのスコアも記録しやすくなります。
                    </p>

                    @if ($inviteQrSvg)
                        <div class="mx-auto mt-4 w-48 max-w-full [&>svg]:h-auto [&>svg]:w-full">
                            {{-- ライブラリが作ったSVG。中身はこのサイトのURL（ランダムな文字列入り）だけなので、そのまま出力してよい。 --}}
                            {!! $inviteQrSvg !!}
                        </div>
                        <p class="mt-2 text-center text-xs text-slate-500">読み取れないときは、このURLを送ってください</p>
                        <p class="mt-1 break-all text-center text-xs text-slate-700">{{ $inviteUrl }}</p>
                    @else
                        <p class="mt-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-900 ring-1 ring-emerald-200">人数分の同行者が登録されました。</p>
                    @endif

                    <h3 class="mt-5 text-sm font-bold text-slate-700">
                        登録済みの同行者（{{ $reservation->companions->count() }} / {{ $reservation->companionLimit() }}人）
                    </h3>
                    <ul class="mt-2 space-y-2">
                        @forelse ($reservation->companions as $companion)
                            <li class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 px-3 py-2 ring-1 ring-slate-200">
                                <span class="min-w-0 truncate font-bold">{{ $companion->nickname }}様</span>
                                {{-- 知らない人が参加してしまったときなどに外せる。外すと、上のQRコードは新しいものに変わる --}}
                                <form method="POST" action="{{ route('companions.remove', $companion) }}" class="shrink-0"
                                    onsubmit="return confirm('{{ $companion->nickname }}様を、同行者から外します。同行者用QRコードは新しいものに変わります。よろしいですか？');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-sm font-bold text-rose-700 underline">外す</button>
                                </form>
                            </li>
                        @empty
                            <li class="text-sm text-slate-500">まだいません。</li>
                        @endforelse
                    </ul>
                </section>
            @endif
        @else
            {{-- ---- 整理券を持っていないとき（代表者でも同行者でもない） ---- --}}
            {{-- 前回の整理券の結果（不在で取り消された、など）。気づいてもらえるように、いちばん上に出す --}}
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

            {{-- 会員証QR。入店やスコアの記録で見せるので、整理券のボタンより上に出す --}}
            @include('partials.member-qr')

            {{--
                整理券は、ここでは発行しない。ボタンを押すと、ゲームと人数を選ぶ画面に移る（2段階）。
                まちがえて押しても、次の画面の「戻る」で引き返せる。
            --}}
            <section class="card">
                <h2 class="text-xl font-bold">整理券</h2>
                <p class="mt-1 text-sm text-slate-600">ダーツ・ビリヤードの順番待ちをするときは、代表の方1人が受け取ってください。</p>

                @if ($isOpen)
                    <a href="{{ route('reservations.create') }}" class="btn btn-primary mt-4 w-full">整理券を受け取る</a>
                @else
                    <p class="mt-4 font-bold text-rose-700">ただいま受付時間外です。</p>
                    @if ($receptionLabels)
                        <p class="mt-2 text-sm text-slate-600">受付時間：{{ implode(' ／ ', $receptionLabels) }}</p>
                    @endif
                @endif
            </section>
        @endif
    </div>
@endsection
