<!DOCTYPE html>
{{--
    教室のプロジェクターに映す、ダーツのランキングの画面（スタッフ専用・StaffRankingController::screen）。
    - 遠くから読めるように、文字の大きさは画面の大きさ（vw・vh）に合わせて変わる（resources/css/ranking-screen.css）
    - 開いておくだけで、{{ $interval }}秒おきに新しい順位に変わる（resources/js/ranking-screen.js）。順位が上がった人の行は光る
    - ヘッダーやメニューは出さない。右上の「全画面」ボタンは、全画面にすると消える。マウスを動かさないとカーソルも消える
--}}
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1c2233">
    <title>ランキング（プロジェクター用） | {{ \App\Enums\GameType::shopName() }}</title>
    @include('partials.site-icons')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Noto+Sans+JP:wght@400;500;600;700;800&display=swap" media="print" onload="this.media='all'">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="rs-body">
    <main id="ranking-screen" class="rs-screen"
        data-url="{{ route('staff.ranking.screen-data') }}"
        data-interval="{{ $interval }}">

        <section class="rs-main" aria-labelledby="rs-title">
            <header class="rs-header">
                <p class="rs-eyebrow">DARTS RANKING</p>
                <h1 id="rs-title" class="rs-title">ダーツ ランキング</h1>
                <p class="rs-note">PPD（1投あたりの点数）の自己ベスト順・{{ \App\Enums\DartsGame::rankingNote() }}{{ config('ticket.ranking_daily', true) ? '・今日の記録' : '' }}</p>
            </header>

            {{-- 最初の表示はサーバーで作る。そのあとは ranking-screen.js が同じ形で作り直す --}}
            <ol id="rs-list" class="rs-list" @if ($data['entries'] === []) hidden @endif>
                @foreach ($data['entries'] as $entry)
                    <li class="rs-row" data-id="{{ $entry['id'] }}" data-rank="{{ $entry['rank'] }}">
                        <span class="rs-rank">{{ $entry['rank'] }}</span>
                        <span class="rs-name">{{ $entry['nickname'] }}</span>
                        <span class="rs-plays">{{ $entry['plays'] }}回</span>
                        <span class="rs-ppd"><small>PPD</small>{{ $entry['ppd'] }}</span>
                    </li>
                @endforeach
            </ol>
            <p id="rs-empty" class="rs-empty" @if ($data['entries'] !== []) hidden @endif>
                まだ記録がありません。<br>最初の1位になろう！
            </p>
        </section>

        <aside class="rs-side" aria-label="整理券のご案内">
            <div class="rs-qr-card">
                <p class="rs-qr-lead">ダーツで遊ぶなら</p>
                <p class="rs-qr-title">整理券はこちら</p>
                <div class="rs-qr">
                    {{-- ライブラリが作ったSVG。中身はこのサイトのURLだけなので、そのまま出力してよい --}}
                    {!! $siteQrSvg !!}
                </div>
                <p class="rs-qr-url">{{ preg_replace('#^https?://#', '', rtrim($siteUrl, '/')) }}</p>
            </div>

            <dl class="rs-stats">
                <div><dt>参加</dt><dd><span id="rs-total">{{ $data['total'] }}</span>人</dd></div>
                <div><dt>更新</dt><dd id="rs-updated">{{ $data['updated_at'] }}</dd></div>
            </dl>
            {{-- サーバーにつながらないとき・ログインが切れたときだけ出す（前の順位は出したままにする） --}}
            <p id="rs-error" class="rs-error" role="status" hidden></p>
        </aside>

        <button type="button" id="rs-fullscreen" class="rs-fullscreen" hidden>全画面にする</button>
    </main>
</body>
</html>
