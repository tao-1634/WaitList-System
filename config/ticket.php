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
    // 使える名前は darts / minigame / billiards（App\Enums\GameType）。
    // ここに無いゲームは、整理券の選択肢から消え、新しく発行もできなくなる。
    // 店舗画面には出店中のゲームだけを出す（ただし、外したゲームに受付中の整理券が残っていれば、片付けられるように出す）。
    'games' => array_values(array_filter(array_map('trim', explode(',', (string) env('TICKET_GAMES', 'darts,minigame'))))),

    // 同時にプレイできる組数（台数）。満台のあいだは「次を呼び出す」ができない。
    'tables' => [
        'darts' => (int) env('TICKET_TABLES_DARTS', 2),
        'minigame' => (int) env('TICKET_TABLES_MINIGAME', 1),
        'billiards' => (int) env('TICKET_TABLES_BILLIARDS', 1),
    ],

    // 1回のプレイ時間（分）。書いたゲームだけ、整理券の選択肢に「1回○分」、店舗画面に終了予定の時刻を出す。
    // 時間になっても自動で退店にはしない（退店はスタッフが押す）。
    'play_minutes' => [
        'minigame' => (int) env('TICKET_PLAY_MINUTES_MINIGAME', 30),
    ],

    // 入店のときに受け取る料金。1人あたりの金額（円）。書いたゲームだけ。0 にすると、そのゲームは料金なし。
    // 組の人数 × この金額を受け取る。整理券の選択肢・マイページに金額を出し、
    // 入店したときに組の合計金額を記録する（集計ページに合計が出る）。
    'entry_fee_per_person' => [
        'darts' => (int) env('TICKET_ENTRY_FEE_DARTS', 100),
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

    // 1組の人数の上限
    'max_party_size' => 4,

    // 呼び出してからこの分数を過ぎても来店がなければ、不在（absence）にする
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

    // 信用するリバースプロキシ（アプリの手前に置く中継サーバー）。
    // 中継サーバーが付ける「元はHTTPSでした」「元のIPアドレスはこれです」という情報を信じる相手。
    // '*' はすべて信用する。開発用のDockerでだけ使う（compose.yml で設定している）。
    // 本番で必要になったら、中継サーバーのIPアドレスだけを書く（'*' はIPアドレスの偽装を許すので使わない）。
    'trusted_proxies' => env('TRUSTED_PROXIES'),

];
