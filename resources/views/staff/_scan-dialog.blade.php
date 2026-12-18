{{--
    照合の結果を出すポップアップ。動きは resources/js/staff-scan.js。
      緑＝入店できた／茶色＝満台なので到着だけ記録した／赤＝照合できなかった（呼び出し中ではない、など）
      青＝プレイ中のお客様だった（「退店にする」を押せる）／紺色＝退店にした
    <dialog> は、HTMLに標準で用意されているポップアップ用の部品。
    開いているあいだは、うしろの画面を操作できない。Escキーでも閉じられる。
--}}
<dialog id="scan-dialog" aria-labelledby="scan-dialog-title" aria-describedby="scan-dialog-message"
    class="m-auto w-[min(92vw,28rem)] rounded-lg text-white shadow-2xl backdrop:bg-black/70">
    <div class="px-6 py-8 text-center">
        <svg class="mx-auto h-24 w-24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path id="scan-dialog-icon" d="" />
        </svg>
        <p id="scan-dialog-title" class="mt-2 text-7xl font-black"></p>
        <p id="scan-dialog-message" class="mt-4 text-2xl font-black text-balance"></p>
        <p id="scan-dialog-detail" class="mt-2 text-base font-bold"></p>
        {{-- プレイ中のお客様のQRを読んだときだけ出す。押すと、店舗画面の「退店」と同じく組の全員が退店になる --}}
        <button type="button" id="scan-dialog-checkout" class="btn mt-6 hidden w-full bg-[#ffe600] py-4 text-xl font-black text-[#111111] hover:bg-[#fff27a]">退店にする（組の全員）</button>
        <button type="button" id="scan-dialog-close" class="btn mt-6 w-full bg-white text-slate-900 hover:bg-slate-100">OK</button>
    </div>
</dialog>
