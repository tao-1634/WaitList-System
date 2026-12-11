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
    <title>入店照合（スキャン専用） | {{ \App\Enums\GameType::shopName() }}</title>
    @include('partials.site-icons')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-black text-white antialiased">
    <div id="scanner" data-fullscreen class="fixed inset-0 flex flex-col">
        {{-- 上の帯：戻る・画面の名前・カメラの切り替え --}}
        <header class="flex items-center justify-between gap-3 bg-black px-4 py-3">
            <a href="{{ route('staff.scan') }}"
                class="inline-flex min-h-11 shrink-0 items-center rounded-lg px-3 text-sm font-bold ring-1 ring-white/40 hover:bg-white/10">
                <span aria-hidden="true">←</span><span class="ml-1">戻る</span>
            </a>
            <h1 class="truncate text-base font-bold">入店照合</h1>
            {{-- 内側と外側のカメラの切り替え。カメラが動いているあいだだけ出る。選んだ向きは端末が覚える。 --}}
            <button type="button" id="camera-switch"
                class="hidden min-h-11 shrink-0 rounded-lg px-3 text-sm font-bold ring-1 ring-white/40 hover:bg-white/10"></button>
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
        <footer class="space-y-2 bg-black px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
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
</body>
</html>
