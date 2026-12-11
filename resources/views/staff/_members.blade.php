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

    タブレットで押しやすいように、1人ずつ1行にして、ボタンは指で押せる大きさ（高さ44px以上）にしている。
    組全体の「退店」（緑のボタン）とまちがえないように、こちらは白地に緑の枠のボタンにしている。
--}}
@php
    $members = collect([$reservation->user])->concat($reservation->companions);
    $canSplit = $reservation->companions->isNotEmpty();
    // 代表者が退店したときに、新しい代表者になる人（いちばん先に参加した同行者）
    $successor = $reservation->companions->first();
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
                        <span class="shrink-0 rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-bold text-indigo-800">代表</span>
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
    </ul>
</div>
