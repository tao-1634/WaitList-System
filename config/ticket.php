<?php

/*
|--------------------------------------------------------------------------
| 整理券システムの設定
|--------------------------------------------------------------------------
| 当日の運用に合わせて変える数字は、すべてこのファイルにまとめてある。
| 変更したら、本番では `php artisan config:clear` を実行すること。
*/

return [

    // 出店するゲーム。カンマ区切りで書く（例：'darts,minigame'、ダーツだけなら 'darts'）。
    // 使える名前は darts / billiards / table_soccer / air_hockey（App\Enums\GameType）。
    // minigame と書くと、ミニゲームの3種類（ビリヤード・テーブルサッカー・エアホッケー）をまとめて出店する。
    // ミニゲームの一部だけ出すときは、種類の名前を書く（例：'darts,billiards,air_hockey'）。
    // ここに無いゲームは、整理券の選択肢から消え、新しく発行もできなくなる。
    // 店舗画面には出店中のゲームだけを出す（ただし、外したゲームに受付中の整理券が残っていれば、片付けられるように出す）。
    'games' => array_values(array_filter(array_map('trim', explode(',', (string) env('TICKET_GAMES', 'darts,minigame'))))),

    // 同時にプレイできる組数（台数）。満台のあいだは「次を呼び出す」ができない。
    // ミニゲームは種類ごとに台数を決める（種類ごとに順番待ちの列がある）。
    'tables' => [
        'darts' => (int) env('TICKET_TABLES_DARTS', 2),
        'billiards' => (int) env('TICKET_TABLES_BILLIARDS', 2),
        'table_soccer' => (int) env('TICKET_TABLES_TABLE_SOCCER', 1),
        'air_hockey' => (int) env('TICKET_TABLES_AIR_HOCKEY', 1),
        // 2026-12-15 までの「ミニゲーム（種類を分けない）」。過去の整理券用
        'minigame' => (int) env('TICKET_TABLES_MINIGAME', 1),
    ],

    // 1組の人数の上限（ゲームごと）。整理券を受け取るときに、この人数までしか選べない。
    'max_party_size' => [
        'darts' => (int) env('TICKET_MAX_PARTY_DARTS', 4),
        'billiards' => (int) env('TICKET_MAX_PARTY_BILLIARDS', 4),
        'table_soccer' => (int) env('TICKET_MAX_PARTY_TABLE_SOCCER', 2),
        'air_hockey' => (int) env('TICKET_MAX_PARTY_AIR_HOCKEY', 2),
        'minigame' => 4,
    ],

    // 1回のプレイ時間（分）。書いたゲームだけ、整理券の選択肢に「1回○分」、店舗画面に終了予定の時刻を出す。
    // 時間になっても自動で退店にはしない（退店はスタッフが押す）。
    'play_minutes' => [
        // ミニゲームは、どの種類も TICKET_PLAY_MINUTES_MINIGAME（種類ごとに変えたいときは、ここに直接書く）。
        'billiards' => (int) env('TICKET_PLAY_MINUTES_MINIGAME', 30),
        'table_soccer' => (int) env('TICKET_PLAY_MINUTES_MINIGAME', 30),
        'air_hockey' => (int) env('TICKET_PLAY_MINUTES_MINIGAME', 30),
        'minigame' => (int) env('TICKET_PLAY_MINUTES_MINIGAME', 30),
    ],

    // 入店のときに受け取る料金。1人あたりの金額（円）。書いたゲームだけ。0 にすると、そのゲームは料金なし。
    // 組の人数 × この金額を受け取る。整理券の選択肢・マイページに金額を出し、
    // 入店したときに組の合計金額を記録する（集計ページに合計が出る）。
    'entry_fee_per_person' => [
        'darts' => (int) env('TICKET_ENTRY_FEE_DARTS', 100),
        // ミニゲームは、どの種類も TICKET_ENTRY_FEE_MINIGAME
        'billiards' => (int) env('TICKET_ENTRY_FEE_MINIGAME', 100),
        'table_soccer' => (int) env('TICKET_ENTRY_FEE_MINIGAME', 100),
        'air_hockey' => (int) env('TICKET_ENTRY_FEE_MINIGAME', 100),
        'minigame' => (int) env('TICKET_ENTRY_FEE_MINIGAME', 100),
    ],

    // 延長（1ゲームだけ延長できる。1組1回まで）の追加料金。1人あたりの金額（円）。
    // 書いたゲームだけ延長できる。店舗画面の「延長」で記録し、組の人数 × この金額を受け取る。
    'extension_fee_per_person' => [
        'darts' => (int) env('TICKET_EXTENSION_FEE_DARTS', 100),
    ],

    // ダーツのゲームの種類（スコア入力で選べるもの）。カンマ区切り。2026年度は延長ができるので 301 だけ。
    // 使える値は 301 / 501（App\Enums\DartsGame）。501 の過去の記録は、そのまま残る。
    'darts_games' => array_values(array_filter(array_map('trim', explode(',', (string) env('TICKET_DARTS_GAMES', '301'))))),

    // 入店できるのは、組の全員（券の人数分）が登録済みのときだけにする（代表者＋同行者 ＝ 人数）。
    // 来ていない人の分は、店舗画面の「人数を1人減らす」で人数を直してから入店する。
    // 当日に困ったときは .env に TICKET_REQUIRE_COMPANIONS=false と書けば、前の動き（登録なしでも入店できる）に戻せる。
    'require_companions' => (bool) env('TICKET_REQUIRE_COMPANIONS', true),

    // 呼び出してからこの分数を過ぎても来店がなければ、不在（absence）にする
    // ダーツのランキングを日ごとに集計する（12/18と12/19で別々のランキング・別々の景品。日本時間の0:00で切り替わる）。
    // マイページ・ランキング・プロジェクター画面・集計ページは「今日」の記録だけで順位を付ける（記録そのものは消えない）。
    // false にすると、前の動き（全部の記録をまとめた1つのランキング）に戻る。
    'ranking_daily' => (bool) env('TICKET_RANKING_DAILY', true),

    // ダーツのランキングの景品。マイページの順位カードに「○時で締め切り・○位までに景品・○時〜○時に受け取りに来てね」を出す。
    // 時刻は毎日（学園祭の各日）同じ時刻・日本時間（config/app.php の timezone）。書式は 'H:i'。
    // 締め切りは案内だけ（締め切ったあとも、スタッフはスコアを記録できる）。
    // 景品をやめるときは TICKET_PRIZE_RANKS=0 にすると、案内を出さない。
    'ranking_prize' => [
        'ranks' => (int) env('TICKET_PRIZE_RANKS', 3),
        'close_at' => (string) env('TICKET_RANKING_CLOSE_AT', '15:30'),
        'pickup_start' => (string) env('TICKET_PRIZE_PICKUP_START', '15:30'),
        'pickup_end' => (string) env('TICKET_PRIZE_PICKUP_END', '16:00'),
    ],

    'call_timeout_minutes' => 30,

    'reception' => [
        // true なら受付時間を無視して、いつでも予約できる（開発・テスト用。本番は false）
        'always_open' => (bool) env('TICKET_RECEPTION_ALWAYS_OPEN', false),

        // 予約を受け付ける時間帯（日本時間）。時刻は仮の値なので、決まったら書き換える。
        'periods' => [
            ['start' => '2026-12-18 10:00', 'end' => '2026-12-18 16:00'],
            ['start' => '2026-12-19 10:00', 'end' => '2026-12-19 16:00'],
        ],
    ],

    // 参加者画面・店舗画面が最新の状態を取りに行く間隔（秒）
    'poll_interval_seconds' => 5,

    // ダーツのスコアの二重記録を防ぐ。
    // 同じ人の記録がこの分数以内にあると、保存する前に「直前に記録があります」と確認を出す。0 にすると確認しない。
    'score_duplicate_minutes' => 5,

    // スコア入力の「プレイした人」のボタンに、退店した組の人を何分まで出しておくか。
    // 退店してからこの分数がたつとボタンから消える（会員証QRを読み取れば記録はできる）。0 にすると退店した人は出さない。
    'score_candidate_after_leave_minutes' => 30,

    // 入店照合の画面で、プレイ中のお客様のQRを読んで「退店にする」を押せるのは、入店してからこの分数がたってから。
    // 入店したばかりの組をうっかり退店にしないため（入店直後に読み直してしまった、など）。0 にすると、いつでも押せる。
    // 店舗画面の「退店」ボタンは、これとは関係なく、いつでも押せる。
    'scan_checkout_after_minutes' => (int) env('TICKET_SCAN_CHECKOUT_AFTER_MINUTES', 5),

    // 信用するリバースプロキシ（アプリの手前に置く中継サーバー）。
    // 中継サーバーが付ける「元はHTTPSでした」「元のIPアドレスはこれです」という情報を信じる相手。
    // '*' はすべて信用する。開発用のDockerでだけ使う（compose.yml で設定している）。
    // 本番で必要になったら、中継サーバーのIPアドレスだけを書く（'*' はIPアドレスの偽装を許すので使わない）。
    'trusted_proxies' => env('TRUSTED_PROXIES'),

];
