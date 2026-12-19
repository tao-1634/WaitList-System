<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- JavaScriptからPOSTするときに使う、CSRF対策のトークン --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- サーバーの現在時刻（ミリ秒）。カウントダウンのずれ補正に使う --}}
    <meta name="server-now" content="{{ now()->getTimestampMs() }}">
    <meta name="theme-color" content="#1c2233">
    <title>@yield('title', '整理券') | {{ \App\Enums\GameType::shopName() }}</title>
    @include('partials.site-icons')
    {{-- 5.1 担当のデザインと同じフォント（DM Sans / Noto Sans JP）。読み込めなくても代わりのフォントで表示される --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    {{--
        フォントのCSSは、読み込み終わりを待たずに画面を出す（media="print" → 読み込み後に "all"）。
        会場のWi-Fiが混んで外部サイトが遅くても、ページの表示が止まらないようにするため。
        読み込めないときは、端末に入っている日本語フォントで表示される。
    --}}
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Noto+Sans+JP:wght@400;500;600;700;800&display=swap" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Noto+Sans+JP:wght@400;500;600;700;800&display=swap"></noscript>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body @class(['ft-body', 'ft-staff' => request()->routeIs('staff.*')])>
    <div class="page-shell">
        <header class="site-header">
            <a class="brand" href="{{ route('home') }}" aria-label="CLUB★PINPOINT {{ \App\Enums\GameType::shopName('・') }}整理券システム">
                {{-- サイトのアイコンと同じ絵（紺の絵だけの画像を、水色の角丸の上にのせる） --}}
                <span class="brand-mark" aria-hidden="true"><img src="{{ asset('brand-mark.png') }}" alt="" width="30" height="30"></span>
                {{-- 店の名前のロゴ（CLUB★PINPOINT）。読み上げは上の aria-label で行う --}}
                <span class="brand-name"><img class="brand-logo" src="{{ asset('club-pinpoint.png') }}" alt="" width="240" height="24"><span><span class="brand-class">2-4B ・ </span><span class="brand-chunk">{{ \App\Enums\GameType::shopName('・') }}</span><span class="brand-chunk">整理券システム</span></span></span>
            </a>

            @auth
                <div class="account-nav">
                    <span>{{ auth()->user()->nickname }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="text-button">ログアウト</button>
                    </form>
                </div>
            @endauth
        </header>

        <main class="ft-main">
            @if (session('status'))
                <p role="status" class="site-status">{{ session('status') }}</p>
            @endif

            @if ($errors->any())
                <div role="alert" class="site-errors">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            @yield('content')
        </main>

        <footer class="site-footer">
            <span>学園祭 整理券システム</span>
            <span>MAKE THE MOST OF YOUR DAY.</span>
        </footer>
    </div>
</body>
</html>
