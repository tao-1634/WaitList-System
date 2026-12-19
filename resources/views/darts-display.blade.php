<!DOCTYPE html>
{{--
    電源が入らないダーツ台の横に置く、点数の表示画面（DartDisplayController::show）。
    - スタッフがスコア入力の「ダーツ盤をタップして計算」で入れた投げが、{{ $interval }}秒おきに映る（resources/js/darts-display.js）
    - ログインなしの閲覧専用（署名付きURL）。リンク・入力欄は置かない（全画面ボタンだけ）。出すのはニックネームと点数だけ
    - 文字の大きさは画面の大きさに合わせて変わり、タブレットの縦でも横でも1画面に収まる（resources/css/darts-display.css）
--}}
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1c2233">
    <meta name="robots" content="noindex, nofollow">
    {{-- 署名付きURLを、ほかのサイトへのリンクなどで外に漏らさない --}}
    <meta name="referrer" content="no-referrer">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="ダーツの点数">
    <title>ダーツの点数 | {{ \App\Enums\GameType::shopName() }}</title>
    @include('partials.site-icons')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Noto+Sans+JP:wght@400;500;600;700;800&display=swap" media="print" onload="this.media='all'">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="dd-body">
    <main id="darts-display" class="dd-screen"
        data-url="{{ $dataUrl }}"
        data-interval="{{ $interval }}">

        <header class="dd-header">
            <div>
                <p class="dd-eyebrow">DARTS SCORE</p>
                <h1 class="dd-title"><span id="dd-game">301</span></h1>
            </div>
            <div class="dd-header-side">
                <button type="button" id="dd-fullscreen" class="dd-fullscreen" hidden>全画面にする</button>
                <p class="dd-updated">更新 <span id="dd-updated">--:--:--</span></p>
            </div>
        </header>

        {{-- 人ごとのカード。darts-display.js が作る（ニックネームは textContent で入れる） --}}
        <section id="dd-players" class="dd-players" aria-live="polite" hidden></section>

        <p id="dd-empty" class="dd-empty">
            スタッフが点数を入れると、ここに表示されます
        </p>

        {{-- つながらないときだけ出す（前の表示は出したままにする） --}}
        <p id="dd-error" class="dd-error" role="status" hidden></p>
    </main>
</body>
</html>
