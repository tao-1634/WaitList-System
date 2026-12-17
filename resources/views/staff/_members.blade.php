{{--
    店舗画面のカードに出す、グループのメンバー（代表者＋同行者）の一覧。
      $reservation … 組の整理券（user と companions を読み込んであること）

    来ていない人・先に帰った人がいるときは、その人の「退店」で、その人だけを退店にする（組の整理券は続く）。
      - 同行者 … グループから外れる
      - 代表者 … いちばん先に参加した同行者が、新しい代表者になる
    退店にした人は、スコア入力の候補から消え、あとで自分の整理券を受け取れるようになる。

    $lane['others'] にこの組が入っていれば、メンバーがほかのゲームの整理券も持っている（例：ミニゲームをプレイ中に、ダーツの順番が来た）。
    スタッフが声をかけられるように、メンバー一覧の上に出す。

    1人だけのグループ（同行者がいない）は、組全体の「退店」「不在」を使うので、ここにはボタンを出さない。

    券の人数より少なく来たとき（例：2名で受け取って1人で来た）は、「ほか ○名（同行者登録なし）」の行の「人数を1人減らす」で直す。
    入店済みなら入店料金も人数分に計算し直す。押せるのは呼び出し中・到着済み・入店から5分以内だけ（延長したあとも不可）。

    タブレットで押しやすいように、1人ずつ1行にして、ボタンは指で押せる大きさ（高さ44px以上）にしている。
    組全体の「退店」（緑のボタン）とまちがえないように、こちらは白地に緑の枠のボタンにしている。
--}}
@php
    $members = collect([$reservation->user])->concat($reservation->companions);
    $canSplit = $reservation->companions->isNotEmpty();
    // 代表者が退店したときに、新しい代表者になる人（いちばん先に参加した同行者）
    $successor = $reservation->companions->first();
    // 組の人数のうち、同行者登録していない人数（代表者と登録済みの同行者を除いた分）
    $unregistered = max(0, $reservation->party_size - 1 - $reservation->companions->count());
@endphp

{{-- 上の組の情報と区切るために、線と余白を入れる --}}
<div class="mt-1 w-full border-t border-slate-200 pt-4">
    @if ($otherTickets = $lane['others'][$reservation->id] ?? null)
        <p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm font-bold text-amber-900 ring-1 ring-amber-300">
            ほかの整理券も利用中：{{ implode('、', $otherTickets) }}
        </p>
    @endif
    <p class="text-xs font-bold text-slate-500">
        メンバー{{ $canSplit ? '（来ていない・先に帰った人だけ「退店」）' : '' }}
    </p>
    <ul class="mt-2 space-y-2">
        @foreach ($members as $member)
            @php
                $isRepresentative = $loop->first;
                $confirm = $isRepresentative
                    ? "{$reservation->id}番の代表 {$member->nickname}様だけを退店にします。新しい代表は {$successor?->nickname}様になります。よろしいですか？"
                    : "{$reservation->id}番の {$member->nickname}様だけを退店にします（グループから外します）。よろしいですか？";
            @endphp
            <li class="flex min-h-15 items-center justify-between gap-4 rounded-lg bg-slate-50 py-2 pl-4 pr-2 ring-1 ring-slate-200">
                <span class="flex min-w-0 items-center gap-2">
                    <span class="min-w-0 truncate font-bold">{{ $member->nickname }}様</span>
                    @if ($isRepresentative)
                        <span class="shrink-0 rounded-lg bg-indigo-100 px-2 py-0.5 text-xs font-bold text-indigo-800">代表</span>
                    @endif
                </span>
                @if ($canSplit)
                    {{-- @js は、JavaScript の文字列として安全な形に変換する（ニックネームに記号が入っていても壊れない） --}}
                    <form method="POST" action="{{ route('staff.members.checkout', [$reservation, $member]) }}" class="shrink-0"
                        onsubmit="return confirm(@js($confirm));">
                        @csrf
                        <button type="submit"
                            class="btn min-h-11 bg-white px-4 text-sm text-emerald-800 ring-2 ring-emerald-500 hover:bg-emerald-50">退店</button>
                    </form>
                @endif
            </li>
        @endforeach
        {{-- 人数のうち、同行者登録していない人。券の人数より少なく来たときは「人数を1人減らす」で直す（入店済みなら料金も人数分に変わる） --}}
        @if ($unregistered > 0)
            <li class="flex min-h-15 items-center justify-between gap-4 rounded-lg bg-slate-50 py-2 pl-4 pr-2 ring-1 ring-slate-200">
                <span class="min-w-0 text-sm text-slate-600">
                    ほか <span class="font-bold text-slate-900">{{ $unregistered }}名</span>（同行者登録なし）
                    {{-- 全員の登録が入店の条件（config ticket.require_companions）。入店前の組にだけ出す --}}
                    @if (config('ticket.require_companions') && in_array($reservation->status, [\App\Enums\ReservationStatus::Calling, \App\Enums\ReservationStatus::Arrived], true))
                        <span class="mt-0.5 block font-bold text-amber-900">⚠ 全員が登録するまで入店できません。来ていない方の分は「人数を1人減らす」</span>
                    @endif
                </span>
                {{-- 呼び出し中・到着済み・入店から5分以内（延長前）だけボタンを出す。押しまちがいを防ぐため --}}
                @if ($reservation->reducePartyBlockedReason() === null)
                    @php
                        $reduceConfirm = "{$reservation->id}番の人数を {$reservation->party_size}名 → " . ($reservation->party_size - 1) . '名にします。'
                            . ($reservation->entry_fee !== null ? '入店料金も人数分に計算し直します。' : '')
                            . 'よろしいですか？';
                    @endphp
                    <form method="POST" action="{{ route('staff.reduce', $reservation) }}" class="shrink-0"
                        onsubmit="return confirm(@js($reduceConfirm));">
                        @csrf
                        <button type="submit"
                            class="btn min-h-11 bg-white px-4 text-sm text-slate-800 ring-2 ring-slate-400 hover:bg-slate-100">人数を1人減らす</button>
                        @if ($deadline = $reservation->reducePartyDeadline())
                            <span class="mt-1 block text-center text-xs text-slate-500">{{ $deadline->format('H:i') }}まで</span>
                        @endif
                    </form>
                @endif
            </li>
        @endif
    </ul>
</div>
