<!DOCTYPE html>
{{--
    入店照合の、スキャンのためだけの画面。
    カメラの映像を画面いっぱいに出し、開いたらすぐカメラを起動する（ヘッダーやメニューは出さない）。
    動き（照合・結果のポップアップ・カメラ）は、ふつうの入店照合の画面と同じ resources/js/staff-scan.js。
    data-fullscreen があると、staff-scan.js がこの画面用の動き（自動でカメラ起動など）に切り替える。
--}}
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    {{-- JavaScriptからPOSTするときに使う、CSRF対策のトークン --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#000000">
    {{--
        「ホーム画面に追加」して、そのアイコンから開いたときに、アドレスバーなしで開くための設定。
        iPhone の Safari はページを全画面にする機能（Fullscreen API）がないので、iPhone ではこれが全画面の代わりになる。
        - scan.webmanifest：開く画面（start_url）をこの画面にし、display を fullscreen にした、この画面専用の設定
        - apple-mobile-web-app-*：manifest を読まない古い iPhone（iOS 16.3 まで）向け。
          status-bar-style の black-translucent は、時計や電池の表示の下まで画面を広げる（上の帯は safe-area でずらす）
    --}}
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="入店照合">
    <title>入店照合（スキャン専用） | {{ \App\Enums\GameType::shopName() }}</title>
    @include('partials.site-icons', ['manifest' => 'scan.webmanifest'])
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-black text-white antialiased">
    <div id="scanner" data-fullscreen class="fixed inset-0 flex flex-col">
        {{-- 上の帯：戻る・画面の名前・カメラの切り替え --}}
        {{-- 上は、ホーム画面から開いたときの時計や電池の表示（safe-area）の分だけ下げる。横向きのときは左右も --}}
        <header class="flex items-center justify-between gap-2 bg-black pt-[max(0.75rem,env(safe-area-inset-top))] pr-[max(1rem,env(safe-area-inset-right))] pb-3 pl-[max(1rem,env(safe-area-inset-left))]">
            <a href="{{ route('staff.scan') }}"
                class="inline-flex min-h-11 shrink-0 items-center rounded-lg px-3 text-sm font-bold ring-1 ring-white/40 hover:bg-white/10">
                <span aria-hidden="true">←</span><span class="ml-1">戻る</span>
            </a>
            <h1 class="min-w-0 flex-1 truncate text-center text-base font-bold">入店照合</h1>
            <div class="flex shrink-0 items-center gap-2">
                {{--
                    照合の音（成功・満台・失敗で別の音）。動きは resources/js/scan-sound.js。
                    iPhone・iPad は画面に一度触れるまで音を出せないので、そのあいだは「タップして音をオン」と出る。
                    幅のせまいスマホでは絵文字だけにして、タイトルが消えないようにする。
                --}}
                <button type="button" id="scan-sound" aria-pressed="false"
                    class="min-h-11 min-w-11 shrink-0 rounded-lg px-2 text-sm font-bold ring-1 ring-white/40 hover:bg-white/10 sm:px-3">
                    <span data-sound-icon aria-hidden="true">🔇</span><span data-sound-label class="max-sm:sr-only">タップして音をオン</span>
                </button>
                {{-- 内側と外側のカメラの切り替え。カメラが動いているあいだだけ出る。選んだ向きは端末が覚える。 --}}
                <button type="button" id="camera-switch"
                    class="hidden min-h-11 shrink-0 rounded-lg px-3 text-sm font-bold ring-1 ring-white/40 hover:bg-white/10"></button>
                {{--
                    全画面の切り替え（ブラウザのタブやアドレスバーを消す）。動きは resources/js/scan-fullscreen.js。
                    iPhone では全画面にできないので、押すと「ホーム画面に追加」の案内を出す。
                    ホーム画面から開いたとき（もう帯がない）は出さない。
                --}}
                <button type="button" id="fullscreen-toggle" aria-label="全画面にする" title="全画面にする" aria-pressed="false"
                    class="hidden min-h-11 min-w-11 shrink-0 place-items-center rounded-lg ring-1 ring-white/40 hover:bg-white/10">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path id="fullscreen-toggle-icon" d="M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5" />
                    </svg>
                </button>
            </div>
        </header>

        {{-- カメラの映像（画面いっぱい） --}}
        <div class="relative min-h-0 flex-1 overflow-hidden bg-black">
            <video class="absolute inset-0 hidden h-full w-full object-cover" muted playsinline></video>

            {{-- 読み取る位置の目安の枠。カメラが動いているあいだだけ出す（周りを少し暗くして、枠を目立たせる） --}}
            <div id="camera-guide" class="pointer-events-none absolute inset-0 hidden place-items-center" aria-hidden="true">
                <div class="aspect-square w-[min(70vw,60vh)] rounded-lg border-4 border-white/90 shadow-[0_0_0_100vmax_rgba(0,0,0,0.35)]"></div>
            </div>

            {{-- カメラが止まっているとき（許可されなかった、など）に出す。押すと起動し直す --}}
            <div id="camera-start" class="absolute inset-0 grid place-items-center p-6">
                <button type="button" id="camera-toggle" class="btn btn-primary min-h-14 px-8 text-lg">カメラを起動する</button>
            </div>
        </div>

        {{-- 下の帯：案内と、QRリーダー・整理番号の入力欄 --}}
        <footer class="space-y-2 bg-black pt-3 pr-[max(1rem,env(safe-area-inset-right))] pb-[max(0.75rem,env(safe-area-inset-bottom))] pl-[max(1rem,env(safe-area-inset-left))]">
            <p id="camera-note" class="text-center text-lg font-bold" aria-live="polite"></p>
            <form method="POST" action="{{ route('staff.checkin') }}" class="mx-auto flex max-w-xl gap-2">
                @csrf
                <label for="code" class="sr-only">QRリーダーで読む／整理番号を入力する</label>
                <input id="code" name="code" type="text" maxlength="100" autocomplete="off" inputmode="numeric"
                    placeholder="QRリーダー／整理番号"
                    class="min-h-12 min-w-0 flex-1 rounded-lg border-0 bg-white/10 px-4 text-base text-white ring-1 ring-white/30 placeholder:text-white/50 focus:ring-2 focus:ring-white focus:outline-none">
                <button type="submit" class="btn shrink-0 bg-white text-slate-900 hover:bg-slate-100">照合</button>
            </form>
        </footer>
    </div>

    @include('staff._scan-dialog')

    {{--
        全画面にできない端末（iPhone）や、全画面を断られたときの案内。動きは resources/js/scan-fullscreen.js。
        data-platform で、iPhone・iPad向け（ios）と、それ以外（other）の手順を出し分ける。
    --}}
    <dialog id="fullscreen-help" aria-labelledby="fullscreen-help-title"
        class="m-auto w-[min(92vw,30rem)] rounded-lg bg-[#1c2233] text-white shadow-2xl ring-1 ring-white/20 backdrop:bg-black/70">
        <div class="space-y-4 px-6 py-6 text-left">
            <h2 id="fullscreen-help-title" class="text-xl font-black">アドレスバーなしで使うには</h2>
            <p id="fullscreen-help-failed" class="text-sm text-white/80" hidden>このブラウザでは全画面にできませんでした。</p>
            <div data-platform="ios" class="space-y-3">
                <p class="text-sm text-white/80">iPhone の Safari は、ページを全画面にする機能がありません。この画面をホーム画面に追加して、そのアイコンから開くと、アドレスバーなしで使えます。</p>
                <ol class="list-decimal space-y-1 pl-5 text-base font-bold">
                    <li>Safari の共有ボタン（□に↑）→「ホーム画面に追加」</li>
                    <li>「Webアプリとして開く」がオンになっているのを確かめて「追加」</li>
                    <li>ホーム画面の「入店照合」アイコンから開く</li>
                </ol>
                <p class="text-sm text-white/80">初めて開いたときは、ログインとカメラの許可がもう一度いります（Safari とは別にログインを覚えるため）。</p>
            </div>
            <div data-platform="other" class="space-y-3" hidden>
                <p class="text-sm text-white/80">ブラウザのメニュー（︙）から「ホーム画面に追加」（または「アプリをインストール」）をして、そのアイコンから開くと、アドレスバーなしで使えます。</p>
            </div>
            <button type="button" id="fullscreen-help-close" class="btn w-full bg-white text-slate-900 hover:bg-slate-100">閉じる</button>
        </div>
    </dialog>
</body>
</html>
