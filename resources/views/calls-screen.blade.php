<!DOCTYPE html>
{{--
    店の外に置くiPadに映す、「いま呼び出し中の番号」だけの画面（CallScreenController::show）。
    - ログインなしで開ける閲覧専用の画面。リンク・ボタン・入力欄は置かない（全画面ボタンだけ）
      出すのはゲームの種類と整理券の番号だけ（ニックネームなどは出さない）
    - 開いておくだけで、{{ $interval }}秒おきに新しい番号に変わる（resources/js/calls-screen.js）。新しく呼んだ番号はしばらく光り、音を鳴らす
      （音は「タップして音をオン」を押したあとだけ。ブラウザの決まりで、1回は画面を触らないと音を出せない）
    - 文字の大きさは画面の大きさに合わせて変わり、iPadの縦でも横でも1画面に収まる（resources/css/calls-screen.css）
    - ホーム画面に追加すると、アドレスバーなしで開ける（public/calls.webmanifest）
--}}
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1c2233">
    {{-- 誰でも開けるページだが、検索結果には出さない --}}
    <meta name="robots" content="noindex, nofollow">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="呼び出し番号">
    <title>呼び出し中の番号 | {{ \App\Enums\GameType::shopName() }}</title>
    @include('partials.site-icons', ['manifest' => 'calls.webmanifest'])
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Noto+Sans+JP:wght@400;500;600;700;800&display=swap" media="print" onload="this.media='all'">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="cs-body">
    <main id="calls-screen" class="cs-screen"
        data-url="{{ route('calls.data') }}"
        data-interval="{{ $interval }}">

        <header class="cs-header">
            <div>
                <p class="cs-eyebrow">NOW CALLING</p>
                <h1 class="cs-title">お呼び出し中の番号</h1>
            </div>
            <div class="cs-header-side">
                <div class="cs-buttons">
                    {{-- iPad の Safari は、画面を1回タップしないと音を出せない（自動再生の制限）。当日はまずこれを押す --}}
                    <button type="button" id="cs-sound" class="cs-sound" data-src="{{ asset('sounds/call-chime.mp3') }}">🔔 タップして音をオン</button>
                    <button type="button" id="cs-fullscreen" class="cs-fullscreen" hidden>全画面にする</button>
                </div>
                <p class="cs-updated">更新 <span id="cs-updated">{{ $data['updated_at'] }}</span></p>
            </div>
        </header>

        <div class="cs-groups" data-groups="{{ count($data['groups']) }}">
            @foreach ($data['groups'] as $group)
                <section class="cs-group" data-group="{{ $group['key'] }}" aria-labelledby="cs-group-{{ $group['key'] }}">
                    <h2 id="cs-group-{{ $group['key'] }}" class="cs-group-title">
                        <small>{{ $group['caption'] }}</small>{{ $group['label'] }}
                    </h2>
                    <div class="cs-lanes" data-lanes="{{ count($group['lanes']) }}">
                        @foreach ($group['lanes'] as $lane)
                            <div class="cs-lane" data-game="{{ $lane['game'] }}">
                                {{-- 枠の中が1種類だけ（ダーツ）のときは、見出しと同じ名前になるので出さない --}}
                                @if (count($group['lanes']) > 1)
                                    <h3 class="cs-lane-title">{{ $lane['label'] }}</h3>
                                @endif
                                {{-- 最初の表示はサーバーで作る。そのあとは calls-screen.js が同じ形で作り直す --}}
                                <ul class="cs-numbers" aria-label="{{ $lane['label'] }}の呼び出し中の番号" @if ($lane['numbers'] === []) hidden @endif>
                                    @foreach ($lane['numbers'] as $number)
                                        <li class="cs-number" data-number="{{ $number }}">{{ $number }}</li>
                                    @endforeach
                                </ul>
                                <p class="cs-none" @if ($lane['numbers'] !== []) hidden @endif>ただいま呼び出し中の番号はありません</p>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <footer class="cs-footer">
            <p class="cs-guide">番号が出た方は、マイページのQRコードをお店のスタッフに見せてください。<br>
                お呼び出しから{{ config('ticket.call_timeout_minutes') }}分を過ぎると、整理券は取り消されます。</p>
            {{-- サーバーにつながらないときだけ出す（前の番号は出したままにする） --}}
            <p id="cs-error" class="cs-error" role="status" hidden></p>
        </footer>
    </main>
</body>
</html>
