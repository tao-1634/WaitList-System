{{--
    店舗画面のカードに出す、同行者の一覧（同行者がいる組だけ）。
      $reservation … 組の整理券（companions を読み込んであること）

    来ていない人・先に帰った人がいるときは、その人の「退店」で、その人だけを組から外す。
    組の整理券（代表者）はそのまま。外された人は、スコア入力の候補から消え、あとで自分の整理券を受け取れるようになる。

    タブレットで押しやすいように、1人ずつ1行にして、ボタンは指で押せる大きさ（高さ44px以上）にしている。
    組全体の「退店」（緑のボタン）とまちがえないように、こちらは白地に緑の枠のボタンにしている。
--}}
@if ($reservation->companions->isNotEmpty())
    {{-- 上の組の情報と区切るために、線と余白を入れる --}}
    <div class="mt-1 w-full border-t border-slate-200 pt-4">
        <p class="text-xs font-bold text-slate-500">同行者（来ていない・先に帰った人だけ「退店」）</p>
        <ul class="mt-2 space-y-2">
            @foreach ($reservation->companions as $companion)
                <li class="flex items-center justify-between gap-4 rounded-lg bg-slate-50 py-2 pl-4 pr-2 ring-1 ring-slate-200">
                    <span class="min-w-0 truncate font-bold">{{ $companion->nickname }}様</span>
                    {{-- @js は、JavaScript の文字列として安全な形に変換する（ニックネームに記号が入っていても壊れない） --}}
                    <form method="POST" action="{{ route('staff.companions.remove', [$reservation, $companion]) }}" class="shrink-0"
                        onsubmit="return confirm(@js("{$reservation->id}番の同行者 {$companion->nickname}様だけを退店にします（組から外します）。よろしいですか？"));">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                            class="btn min-h-11 bg-white px-4 text-sm text-emerald-800 ring-2 ring-emerald-500 hover:bg-emerald-50">退店</button>
                    </form>
                </li>
            @endforeach
        </ul>
    </div>
@endif
