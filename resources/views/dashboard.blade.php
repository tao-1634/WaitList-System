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
                        {{-- 呼び出されたことに気づいてもらえるように、赤で強く出す --}}
                        <div class="mt-4 rounded-xl bg-rose-600 px-4 py-4 text-white ring-2 ring-rose-700">
                            <p class="text-2xl font-black">お呼び出し済みです</p>
                            <p class="mt-1 text-3xl font-black tabular-nums"
                                data-deadline="{{ $reservation->callDeadline()->getTimestampMs() }}"></p>
                            <p class="mt-1 text-sm font-bold">以内にお店までお越しください。</p>
                        </div>
                        @break

                    @case(ReservationStatus::Arrived)
                        {{-- 来店したが満台だったとき。30分の期限は止まっている。 --}}
                        <div class="mt-4 rounded-xl bg-sky-100 px-4 py-4 ring-2 ring-sky-400">
                            <p class="text-xl font-black text-sky-900">到着を確認しました</p>
                            <p class="mt-1 text-sm font-bold text-sky-900">
                                ただいま満台です。台が空きしだい、スタッフが優先してご案内します。お店の近くでお待ちください。
                            </p>
                        </div>
                        <p class="mt-3 text-xs text-slate-500">到着の確認後は、整理券を取り消せません。お帰りの際は、スタッフにお声がけください。</p>
                        @break

                    @case(ReservationStatus::Entering)
                        <p class="mt-4 rounded-xl bg-emerald-100 px-4 py-4 text-xl font-black text-emerald-900">プレイ中です。お楽しみください！</p>
                        @break
                @endswitch

                {{-- 取り消せるのは、店に到着する前（順番待ち・呼び出し中）だけ。サーバー側の ReservationService::cancel でも同じ判定をしている --}}
                @if (in_array($reservation->status, [ReservationStatus::Reserved, ReservationStatus::Calling], true))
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
