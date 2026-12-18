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
        {{-- data-waiting-ahead（値は整理番号）は resources/js/dashboard.js が数秒おきに書き換える --}}
        <div class="waiting-count">
            <span class="waiting-label">あなたの前の待ち組数</span>
            <p><strong data-waiting-ahead="{{ $ticket->id }}" class="tabular-nums">{{ $waitingAhead }}</strong><span>組</span></p>
        </div>
        @if ($ticket->held_at)
            {{-- スタッフが呼び出しを保留した整理券。順番待ちの最優先で待っている --}}
            <div class="mt-4 rounded-lg bg-indigo-50 px-4 py-3 ring-2 ring-indigo-300">
                <p class="font-black text-indigo-900">呼び出しを保留中です</p>
                <p class="mt-1 text-sm font-bold text-indigo-900">次に台が空いたら、優先してお呼びします。ほかのゲームをプレイ中のときは、終わってからお呼びします。</p>
            </div>
        @else
            <p class="ticket-status-message">順番が来たら、この画面でお知らせします。</p>
        @endif
        @break

    @case(ReservationStatus::Calling)
        {{-- 呼び出されたことに気づいてもらえるように、赤で強く出す --}}
        <div class="mt-4 rounded-lg bg-rose-600 px-4 py-4 text-white ring-2 ring-rose-700">
            <p class="text-xl font-black">お呼び出し済みです</p>
            <p class="mt-1 text-2xl font-black tabular-nums"
                data-deadline="{{ $ticket->callDeadline()->getTimestampMs() }}"></p>
            <p class="mt-1 text-sm font-bold">以内にお店までお越しください。</p>
        </div>
        @break

    @case(ReservationStatus::Arrived)
        {{-- 来店したが満台だったとき。30分の期限は止まっている。 --}}
        <div class="mt-4 rounded-lg bg-sky-100 px-4 py-4 ring-2 ring-sky-400">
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
        <p class="mt-4 rounded-lg bg-emerald-100 px-4 py-4 text-xl font-black text-emerald-900">プレイ中です。お楽しみください！</p>
        {{-- 遊んでいる台（台が2つ以上あるゲームだけ。1台なら迷わない） --}}
        @if ($ticket->tableLabel() !== null && $ticket->game_type->tables() > 1)
            <p class="ticket-status-message font-bold">あなたの台：{{ $ticket->tableLabel() }}</p>
        @endif
        @if ($ticket->extended_at)
            <p class="ticket-status-message font-bold">1ゲーム延長しました（追加料金 {{ number_format($ticket->extension_fee) }}円）。</p>
        @endif
        {{-- 1回のプレイ時間が決まっているゲーム（ミニゲーム）だけ、終わりの時刻の目安を出す --}}
        @if ($endsAt = $ticket->playEndsAt())
            <p class="ticket-status-message">1回{{ $ticket->game_type->playMinutes() }}分です。{{ $endsAt->format('H:i') }}ごろに終了します。</p>
        @endif
        @break
@endswitch
