{{--
    自動で点数を計算できない台のための「ダーツ盤をタップして計算」。
    スタッフが目で見て、刺さったところを画面の盤でタップすると、残りの点数と投げた本数を計算して、
    上の「ラウンド数」「残りの点数」に自動で入れる。動きは resources/js/staff-dart-pad.js。
    何人かを選んでいるときは、上の「投げている人」で切り替える（1人ずつ別々に計算する）。
    サーバーに送るのは今までと同じ2つの数字だけなので、ここで入れた内訳は保存されない。
--}}
<details id="dart-pad" class="group rounded-lg bg-slate-50 ring-1 ring-slate-300" data-display-url="{{ route('staff.scores.display') }}">
    <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 px-4 font-bold text-slate-900 [&::-webkit-details-marker]:hidden">
        <span>自動で計算できない台：ダーツ盤をタップして計算</span>
        <span aria-hidden="true" class="text-indigo-700 transition group-open:rotate-180">▼</span>
    </summary>

    <div class="space-y-3 px-3 pb-4">
        {{-- 投げている人。選んだ人の数だけJSがボタンを作る。押した人の分を計算する --}}
        <div data-pad="players-area">
            <p class="text-xs font-bold text-slate-600">投げている人</p>
            <p data-pad="no-player" class="mt-1 rounded-lg bg-white px-3 py-2 text-sm font-bold text-rose-700 ring-1 ring-slate-300">先に上の「プレイした人」を選んでください。</p>
            <div data-pad="players" class="mt-1 flex flex-wrap gap-2"></div>
            <label data-pad="auto-next-area" class="mt-2 hidden items-center gap-2 text-sm font-bold text-slate-700">
                <input type="checkbox" data-pad="auto-next" class="size-5 accent-[#00c6e1]" checked>
                ラウンドが終わったら、次の人に自動で切り替える
            </label>
        </div>

        {{-- いまの状態 --}}
        <div class="grid grid-cols-3 gap-2 text-center">
            <div class="rounded-lg bg-white px-2 py-2 ring-1 ring-slate-300">
                <p class="text-xs font-bold text-slate-600">残り</p>
                <p data-pad="remaining" aria-live="polite" class="text-3xl font-black tabular-nums text-indigo-700">301</p>
            </div>
            <div class="rounded-lg bg-white px-2 py-2 ring-1 ring-slate-300">
                <p class="text-xs font-bold text-slate-600">ラウンド</p>
                <p data-pad="round" class="text-3xl font-black tabular-nums text-slate-900">1</p>
            </div>
            <div class="rounded-lg bg-white px-2 py-2 ring-1 ring-slate-300">
                <p class="text-xs font-bold text-slate-600">投げた本数</p>
                <p data-pad="darts" class="text-3xl font-black tabular-nums text-slate-900">0</p>
            </div>
        </div>

        {{-- このラウンドの3投 --}}
        <div class="grid grid-cols-3 gap-2" aria-label="このラウンドの3投">
            @for ($i = 0; $i < 3; $i++)
                <p data-pad="slot" class="rounded-lg bg-[#283149] py-2 text-center text-xl font-black tabular-nums text-slate-500 ring-1 ring-slate-200">−</p>
            @endfor
        </div>

        <p data-pad="message" role="status" class="hidden"></p>

        {{--
            ダーツ盤。刺さったところをタップする。盤は resources/js/dart-board.js が描く。
            ダブル・トリプルの輪は、指で押しやすいように本物より太くしてある。
            touch-manipulation … 素早く2回押しても、画面が拡大されないようにする
        --}}
        {{-- 盤の輪の見方。盤の中にも「T20」「D20」と書いてある --}}
        <p class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-sm font-bold text-slate-700">
            <span><span class="rounded bg-[#11151f] px-1.5 py-0.5 text-[#ffffff] ring-1 ring-[#6b7280]">T20</span> 内側の輪＝<strong class="text-slate-900">3倍（トリプル）</strong></span>
            <span><span class="rounded bg-[#11151f] px-1.5 py-0.5 text-[#ffffff] ring-1 ring-[#6b7280]">D20</span> 外側の輪＝<strong class="text-slate-900">2倍（ダブル）</strong></span>
        </p>
        <p data-pad="last" aria-live="polite" class="text-center text-sm font-bold text-slate-700">刺さったところをタップ</p>
        <svg data-pad="board" role="img" aria-label="ダーツ盤。刺さったところをタップすると、その点数が入ります"
            class="mx-auto block aspect-square w-full max-w-[26rem] cursor-pointer touch-manipulation select-none"></svg>

        <div class="grid grid-cols-2 gap-2">
            <button type="button" data-pad="miss" class="btn btn-quiet">MISS（0点）</button>
            <label class="flex min-h-12 cursor-pointer items-center gap-2 rounded-lg px-3 text-sm font-bold text-slate-700 ring-1 ring-slate-300">
                <input type="checkbox" data-pad="fat-bull" class="size-5 accent-[#00c6e1]">
                ブル全部50点
            </label>
        </div>

        <div class="grid grid-cols-2 gap-2">
            <button type="button" data-pad="undo" class="btn btn-quiet">1投取り消し</button>
            <button type="button" data-pad="reset" class="btn btn-danger">この人を最初から</button>
        </div>

        {{--
            台の横に置く、点数の表示画面（DartDisplayController）。ここで入れた投げが、数秒おきにそちらに映る。
            台の横の端末では、スタッフでログインしないで、このQRコード（またはURL）から開く。
        --}}
        <div class="rounded-lg bg-white px-3 py-3 ring-1 ring-slate-300">
            <p class="text-sm font-black text-slate-900">お客さん向けの点数表示（台の横のタブレットなど）</p>
            <p data-pad="display-status" class="mt-1 text-xs font-bold text-slate-600">ここで入れた投げが、表示の画面に2秒ほどで映ります。</p>
            <details class="mt-2">
                <summary class="cursor-pointer text-sm font-bold text-indigo-700">表示の画面を開くQRコード・URL</summary>
                <div class="mt-2 flex flex-wrap items-center gap-3">
                    {{-- ライブラリが作ったSVG。中身はこのサイトのURLだけなので、そのまま出力してよい --}}
                    <div class="w-36 shrink-0 rounded bg-white [&>svg]:h-auto [&>svg]:w-full">{!! $displayQrSvg !!}</div>
                    <div class="min-w-0 flex-1 space-y-2 text-xs text-slate-600">
                        <p>台の横の端末のカメラでこのQRコードを読んで開きます（ログインはしません）。開いたら「全画面にする」。</p>
                        <a href="{{ $displayUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-quiet w-full">この端末で開く</a>
                        <p>このURLを知っている人は表示を見られます（ニックネームと点数だけ）。SNSなどには載せないでください。</p>
                    </div>
                </div>
            </details>
        </div>

        <ol data-pad="history" class="space-y-1 text-sm text-slate-700" aria-label="ラウンドごとの内訳（新しい順）"></ol>

        <p class="text-xs text-slate-500">
            タップするたびに、上の「ラウンド数」「残りの点数」（いま投げている人の欄）が自動で書き換わります。押しまちがえたら「1投取り消し」（最後に入れた1投を、だれの分でも取り消します）。<br>
            「最初から」は、いま投げている人の分だけを消します。<br>
            0より下になったら「バースト」（そのラウンドは0点）。<br>
            「ブル全部50点」… 真ん中の内側・外側のどちらに当たっても50点にする設定（ファットブル）。ほかの台の設定に合わせてください。
        </p>
    </div>
</details>
