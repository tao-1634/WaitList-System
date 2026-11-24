{{--
    整理券の状態（待ち組数・呼び出し・到着済み・プレイ中）。マイページで使う。
      $ticket       … 表示する整理券（代表者なら自分の、同行者なら組の整理券）
      $waitingAhead … 自分より前の組数（順番待ちのときだけ）
      $isCompanion  … 同行者として見ているときは true
--}}
@php
    use App\Enums\ReservationStatus;
@endphp

@switch($ticket->status)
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
                data-deadline="{{ $ticket->callDeadline()->getTimestampMs() }}"></p>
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
        @unless ($isCompanion)
            <p class="mt-3 text-xs text-slate-500">到着の確認後は、整理券を取り消せません。お帰りの際は、スタッフにお声がけください。</p>
        @endunless
        @break

    @case(ReservationStatus::Entering)
        <p class="mt-4 rounded-xl bg-emerald-100 px-4 py-4 text-xl font-black text-emerald-900">プレイ中です。お楽しみください！</p>
        @break
@endswitch
