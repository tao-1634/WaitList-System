{{--
    店舗画面のカードに出す、同行者の一覧（同行者がいる組だけ）。
      $reservation … 組の整理券（companions を読み込んであること）

    来ていない人・先に帰った人がいるときは、「外す」で組から外す。
    外された人は、スコア入力の候補から消え、あとで自分の整理券を受け取れるようになる。
--}}
@if ($reservation->companions->isNotEmpty())
    <div class="mt-2 flex flex-wrap items-center gap-1.5 text-sm">
        <span class="text-xs font-bold text-slate-500">同行者</span>
        @foreach ($reservation->companions as $companion)
            <span class="inline-flex max-w-full items-center gap-1 rounded-full bg-slate-100 py-0.5 pl-2.5 pr-1 ring-1 ring-slate-200">
                <span class="min-w-0 truncate font-bold">{{ $companion->nickname }}様</span>
                {{-- @js は、JavaScript の文字列として安全な形に変換する（ニックネームに記号が入っていても壊れない） --}}
                <form method="POST" action="{{ route('staff.companions.remove', [$reservation, $companion]) }}" class="shrink-0"
                    onsubmit="return confirm(@js("{$reservation->id}番の同行者 {$companion->nickname}様を、組から外します。来ていない・先に帰ったときに使います。よろしいですか？"));">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="rounded-full px-2 py-0.5 text-xs font-bold text-rose-700 underline hover:bg-rose-50">外す</button>
                </form>
            </span>
        @endforeach
    </div>
@endif
