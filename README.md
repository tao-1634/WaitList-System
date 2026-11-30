# 整理券発行（予約）システム

2026年度 学園祭「ダーツ＆ビリヤード店」の整理券Web予約システム。

- 開催日: 2026-12-18（金）・19（土）
- 構成: Laravel 12 ＋ MySQL、画面は Blade ＋ Tailwind CSS
- 開発環境: Docker（PHP 8.3・MySQL 8.0・Node.js 22）。手順は下の「Dockerで動かす」
- 設計書: Notionの「学園祭 / 【外部設計書】整理券発行（予約）システム」が原本。このリポジトリには設計書を置かない。

## できること

| 画面 | URL | 内容 |
|---|---|---|
| アカウント作成（参加者） | `/register` | ニックネームとパスワードでアカウントを作る（整理券はここでは発行しない） |
| マイページ（参加者） | `/dashboard` | 会員証QR、整理番号、待ち組数、呼び出しのカウントダウン、取り消し、「整理券を受け取る」ボタン |
| 整理券を受け取る（参加者） | `/reservations/create` | ゲームと人数を選んで整理券を発行する。マイページのボタンから来る2段階の画面で、「戻る」で引き返せる |
| 同行者として参加（参加者） | `/join/{ランダムな文字列}` | 代表者のマイページに出る「同行者用QRコード」を読むと開く。参加すると、組の整理番号と呼び出しが自分のマイページにも出る。同行者は整理券を受け取れない |
| ランキング（参加者） | `/ranking` | ダーツのランキング（上位10人）と自分の順位。見ているあいだに呼ばれたら、お知らせが出る |
| 店舗画面（スタッフ） | `/staff` | 待機列、次のお客様を呼び出す（何組でも同時に呼び出し中にできる）、到着済みのお客様を入店させる、不在にする、退店 |
| 入店照合（スタッフ） | `/staff/scan` | 会員証QRの読み取り（カメラ／専用リーダー／整理番号の手入力）。台が空いていれば入店、満台なら「到着済み」として記録する。結果はポップアップで出る（緑＝成功、茶色＝満台、赤＝失敗）。カメラは内側が初期値で、外側に切り替えられる |
| スコア入力（スタッフ） | `/staff/scores` | ダーツのスコアの記録、修正、削除。プレイした人は「プレイ中の人のボタン」か「会員証QRのカメラ読み取り」で選ぶ（名前の手入力はできない）。同じ人の記録が5分以内にあると、保存する前に確認を出す（二重記録の防止）。候補のボタンには、今回の来店で記録した回数と時刻が出る |
| 集計（スタッフ） | `/staff/summary` | 全員のランキング、来店の集計、CSVダウンロード |

### ダーツのランキングのルール

- 対象はダーツだけ。ゲームは 301 と 501（`app/Enums/DartsGame.php`）。
- **PPD（1投あたりの点数）＝ 獲得した合計点数 ÷ 投げた総ダーツ本数**。獲得した合計点数は「ゲームの点数（301 / 501）− 残りの点数」。
- 301 と 501 は区別せず、1つのランキングにまとめる。
- 1人につき、自己ベスト（PPDがいちばん高かった回）で順位を決める。同じPPDの人は同じ順位。
- スコアは、スタッフが `/staff/scores` で入力する。参加者は自分では入力できない。
- プレイする人は全員アカウントを作る。スタッフは、ニックネームか会員証QRで本人を選んで記録する。
- マイページには上位10人と自分の順位が出る。全員の順位は、スタッフの集計ページで見られる。

## 最初にやること（全員）

1. [GitHub Desktop](https://desktop.github.com/) をインストールして、GitHubアカウントでサインインする。
2. このリポジトリを手元にコピー（clone）する。手順は下の「cloneのしかた」。
3. [CONTRIBUTING.md](CONTRIBUTING.md) を読む。

### cloneのしかた（GitHub Desktop）

1. メニューの `File > Clone repository` を開いて、`URL` タブを選ぶ。
2. 上の欄に、このリポジトリのURLを入れる。

```
https://github.com/tao-1634/WaitList-System.git
```

3. **保存先（Local path）を、OneDriveの外に変える。** 初期値は `C:\Users\（ユーザー名）\OneDrive\ドキュメント\GitHub\...` になっていることが多い。「Choose...」を押して、次のようなフォルダを選ぶ（`GitHub` フォルダがなければ、右クリック →「新規作成」→「フォルダー」で作る）。

```
C:\Users\（ユーザー名）\GitHub\WaitList-System
```

4. 「Clone」を押す。
5. 上の `Current Branch` を押して、動かしたいブランチを選ぶ。`main` にまだコードが入っていない場合は、作業中のブランチ（例: `feature/claude-ticket-system`）を選ぶ。

保存先をOneDriveの外にする理由:

- **OneDriveが大量のファイルを同期しようとする。** Laravelを動かすと、`vendor` と `node_modules` に数万個のファイルができる。OneDrive（Microsoftのクラウド同期フォルダ）がそれを全部アップロードしようとして、PCが重くなったり、同期エラーが出たりする。
- **Dockerの動作が不安定になることがある。** OneDriveには、ファイルの実体をクラウドに置いて、必要なときだけダウンロードする機能がある。Dockerがファイルを読むときに、これと相性が悪い場合がある。
- **パスに日本語（ドキュメント）が入る。** 開発ツールの中には、日本語を含むパスでエラーになるものがある。

すでにOneDriveの中にcloneしてしまった場合は、GitHub Desktopを閉じてから、フォルダごと上の場所に移動する。そのあとGitHub Desktopを開き、「見つからない」と表示されたリポジトリで「Locate...」を押して、移動先のフォルダを選ぶ。

## Dockerで動かす（Windows）

必要なのは [Docker Desktop](https://www.docker.com/products/docker-desktop/) と GitHub Desktop だけ。PHPやMySQLを自分のPCに入れる必要はない。

用語:

- **イメージ**: コンテナの設計図。PHPやMySQLが入った状態をひとまとめにしたもの。
- **コンテナ**: イメージから作った、実際に動いている環境。このプロジェクトでは `app`（PHP・Composer・Node.js）と `mysql`（データベース）の2つが動く。
- **compose.yml**: 「どのコンテナを、どんな設定で動かすか」を書いたファイル。

### 初回だけやること

1. Docker Desktop を起動する（左下が緑色の「Engine running」になるまで待つ）。
2. GitHub Desktop でこのリポジトリをcloneして、`Current Branch` から動かしたいブランチを選ぶ（上の「cloneのしかた」を参照。**保存先はOneDriveの外にする**）。
3. GitHub Desktop のメニュー `Repository > Open in Command Prompt` を選ぶ。黒い画面（コマンドを打つ画面）が、このフォルダで開く。
4. 設定ファイルのひな形をコピーする。

```bash
copy .env.example .env
```

5. `.env` をメモ帳で開く。

```bash
notepad .env
```

6. `DB_PASSWORD=` の右に、自分で決めたパスワード（半角英数字）を書いて保存する。これは自分のPCの中だけで使うDBのパスワード。**`.env` は人に渡さない・コミットしない**（`.gitignore` で除外済み）。

7. コンテナを作って起動する。

```bash
docker compose up -d --build
```

8. 準備の進み具合を見る。初回はライブラリの取得があるので、5〜10分かかることがある。

```bash
docker compose logs -f app
```

`準備ができました` と出たら完了。`Ctrl + C` でログの表示を止める（コンテナは動いたまま）。

9. ブラウザで http://localhost:8000 を開いて、登録画面が出ればOK。

### タブレットやスマホから開く（カメラを使うとき）

カメラは、ブラウザの決まりで **HTTPS（通信を暗号化するHTTP）のページか、`localhost` でしか使えない**。タブレットから `http://PCのIPアドレス:8000` で開くと、カメラは起動しない。そのため、開発用のHTTPSを用意している（`https` コンテナ）。

1. PCとタブレットを、同じWi-Fiにつなぐ。
2. PCのIPアドレスを調べる。コマンドプロンプトで次を実行して、`IPv4 アドレス` の値（例: `192.168.1.23`）を見る。

```bash
ipconfig
```

3. タブレットのブラウザで `https://（PCのIPアドレス）:8443` を開く（例: `https://192.168.1.23:8443`）。`http` ではなく `https`。
4. 「この接続ではプライバシーが保護されません」のような警告が出る。開発用の証明書（自己署名証明書）を使っているためで、自分のPCにつないでいるとわかっているので進んでよい。
    - Chrome: `詳細設定` → `（IPアドレス）にアクセスする（安全ではありません）`
    - Safari: `詳細を表示` → `このWebサイトを閲覧`
5. カメラの許可を聞かれたら、許可する。

つながらないときは、Windowsのファイアウォールが止めていないか、学校のWi-Fiが端末どうしの通信を禁止していないかを確認する（その場合は、PCかスマホのテザリングで試す）。

**警告を無視して進んでよいのは、自分のPCの開発環境だけ。** ふだんのサイトで同じ警告が出たら、進まないこと。本番のレンタルサーバーでは、正式な証明書（無料SSL）を使うので警告は出ない。

### スタッフのアカウントを作る

```bash
docker compose exec app php artisan staff:create
```

ニックネームとパスワード（12文字以上）を聞かれるので入力する。作ったアカウントでログインすると、店舗画面に移動する。

### ふだん使うコマンド

`docker compose exec app ○○` は、「`app` コンテナの中で ○○ を実行する」という意味。

| やりたいこと | コマンド |
|---|---|
| 起動する | `docker compose up -d` |
| 止める | `docker compose down` |
| ログを見る | `docker compose logs -f app` |
| テストを実行する | `docker compose exec app php artisan test` |
| 画面（Blade・CSS・JS）の変更を反映する | `docker compose exec app npm run build` |
| `.env` の変更を反映する | `docker compose restart app` |
| DBを空にして作り直す（**全データが消える**） | `docker compose exec app php artisan migrate:fresh` |

テストはメモリ上のSQLiteで動くので、MySQLの中身は変わらない。

### うまくいかないとき

| 症状 | 対処 |
|---|---|
| `DB_PASSWORD に、自分で決めたパスワードを入れてください` と出る | 手順4〜6ができていない。`.env` があるか、`DB_PASSWORD=` の右が空でないかを確認する |
| `port is already allocated`（8000番が使用中）と出る | `.env` に `APP_PORT=8080` を足して `docker compose up -d` し直す。URLは http://localhost:8080 になる |
| 登録画面でエラーになり、ログに `Access denied` と出る | 初回の起動後に `DB_PASSWORD` を変えた場合に起きる。`docker compose down -v` でDBごと消してから（**全データが消える**）、`docker compose up -d` し直す |
| `docker` コマンドが見つからない／つながらない | Docker Desktop が起動しているか確認する |
| 起動がとても遅い、ファイルの同期エラーが出る | フォルダがOneDriveの中にないか確認する（上の「cloneのしかた」を参照） |
| ページの表示が毎回遅い | `docker compose up -d --build` で作り直す（PHPを速くする設定が入る。初回だけライブラリの入れ直しで数分かかる）。それでも遅いときは、`docker compose logs -f app` を見ながらページを開いて、どこで止まっているかを確認する |
| PC側の `vendor` フォルダが空 | 正常。速くするために、`vendor` はDockerの中に置いている。中身を見たいときは `docker compose exec app ls vendor` |
| `https://〜:8443` で開くと画面の見た目が崩れる | `docker compose up -d` をやり直して、`app` コンテナを作り直す（`TRUSTED_PROXIES` の設定が入る） |
| 画面の見た目が崩れている | `docker compose exec app npm run build` を実行する |

## 設定（当日に変える数字）

[config/ticket.php](config/ticket.php) にまとめてある。

| 項目 | 初期値 | 説明 |
|---|---|---|
| `tables` | ダーツ2・ビリヤード1 | 同時にプレイできる組数。`.env` の `TICKET_TABLES_DARTS` などでも変えられる |
| `max_party_size` | 4 | 1組の人数の上限 |
| `call_timeout_minutes` | 30 | 呼び出しから不在になるまでの分数 |
| `score_duplicate_minutes` | 5 | 同じ人のスコアがこの分数以内にあると、保存する前に確認を出す。0 で確認しない |
| `reception.periods` | 12/18・19 の 10:00〜16:00（仮） | 予約を受け付ける時間帯。**時刻は仮の値なので、決まったら書き換える** |
| `reception.always_open` | `false` | `.env` の `TICKET_RECEPTION_ALWAYS_OPEN=true` で、いつでも予約できる（開発用） |

## コードの読み方

| 場所 | 中身 |
|---|---|
| `routes/web.php` | URLと処理の対応表。まずここから読むと全体がわかる |
| `app/Services/ReservationService.php` | **整理券のルールの本体**（発行・呼び出し・照合・退店・30分ルール） |
| `app/Services/RankingService.php` | ダーツのランキングの計算（自己ベスト、同順位の扱い） |
| `app/Models/DartScore.php` | ダーツのスコア。PPDの計算はここ |
| `app/Support/Csv.php` | CSVダウンロード（Excel向けの文字化け対策と、数式インジェクション対策） |
| `app/Models/Reservation.php` | 予約のモデル。ステータスを変える `applyStatus()` がある |
| `app/Enums/` | ステータスやゲーム種別の定義 |
| `app/Http/Controllers/` | 画面ごとの処理。ルールは書かず、Serviceを呼ぶだけ |
| `database/migrations/` | テーブル定義 |
| `resources/views/` | 画面（Blade） |
| `resources/js/` | 待ち組数の自動更新、カウントダウン、QRの読み取り |
| `compose.yml`、`docker/` | 開発用のDocker構成 |
| `tests/Feature/` | 自動テスト。「どう動くのが正しいか」の一覧としても読める |

### 外部設計書から変えたところ

- アカウント作成と整理券の発行は、別のページに分けた（ランキングに載るために、整理券を取らない同じ組の人もアカウントを作るため）。
- ダーツのランキング（`dart_scores` テーブル）、スコア入力、集計のページを追加した。
- `reservations.user_id` は、ニックネームの文字列ではなく `users.id`（数値）。ニックネームは `users.nickname` で重複禁止にしている。
- 会員証QRの中身は、推測できないランダムな文字列（`users.qr_token`）。ニックネームやIDを入れると、他人のQRを自作できてしまうため。
- 「1アカウント1予約」は、画面だけでなくDBのUNIQUE制約でも守っている（`active_user_id` の列）。2台の端末で同時に押されても二重にならない。
- **呼び出し中（calling）のお客様がまだ来ていなくても、空いている台があれば次のお客様を呼び出せる。** 30分待つあいだ、台を空けたままにしないため。外部設計書の「callingはゲームごとに1組」というルールは外した。
- **`arrived`（到着済み）という状態を足した。** 先に呼び出されたお客様が遅れて来たとき、あとから呼んだお客様で満台になっていることがある。そのときは入店ではなく「到着済み」にして、30分の期限を止める。台が空いたら、新しい呼び出しより先に、到着した順で入店させる（店舗画面の「入店させる」か、もう一度QRを読む）。
- 台数を超えて入店させないために、呼び出し・入店のときは、そのゲームの「終わっていない予約」をまとめてロックしてから組数を数えている（`ReservationService::lockLane()`）。
- 30分の不在キャンセルは、cronを使わない。画面の表示や操作のたびに、`called_at` と今の時刻を比べて更新する。
- 呼び出し中（calling）でも、本人が取り消せる（来られないとわかった人が、次の人に順番を譲れるように）。ただし、店に到着したあと（arrived・entering）は取り消せない。到着済みの人には台を取っておいているので、帰るときはスタッフが店舗画面の「不在」で取り消す。
- **同行者（代表者といっしょに来た人）を、整理券に結びつけられるようにした**（`reservation_companions` テーブル）。代表者のマイページに出る同行者用QRコード（中身は `reservations.invite_token` 入りのURL）を読んで参加する。
  - 同行者は、組の整理券が終わるまで（順番待ち〜プレイ中）、自分では整理券を受け取れない。同じ組が2回並ぶのを防ぐため。
  - 参加できるのは、人数から代表者を引いた人数まで。代表者は同行者を外せる（外すと同行者用QRコードは作り直され、古いQRコードでは参加し直せない）。同行者は自分で抜けられる（プレイ中を除く）。
  - スコア入力の画面では、プレイ中の組の同行者もボタンで選べる。
  - 同行者用QRコードを読まずに、自分で整理券を取ってしまう人までは防げない（だれが同じ組かは、システムには分からないため）。受付での案内とあわせて使う。
- 参加者は、登録・ログインすると自動で「ログイン状態を保持」になる（有効期間は3日間）。待っているあいだにログアウトされて、整理券が見られなくなるのを防ぐため。スタッフは共用の端末で使うので保持しない。
- パスワードの再発行は未実装（あとから追加する予定）。

### 授業（Laravel 9）との違い

モデル・コントローラ・Blade・マイグレーション・ルーティングの書き方は、ほぼ同じ。違うのは次の点。

- `app/Http/Kernel.php` がない。ミドルウェアの登録は `bootstrap/app.php` に書く。
- `app/Console/Kernel.php` もない。`app/Console/Commands/` に置いたコマンドは自動で登録される。
- `config/` のファイルが少ない（使うものだけ置く方式になった）。
- モデルの `$casts` プロパティは、`casts()` メソッドに書く形が標準になった。

Laravel 9は公式のセキュリティ修正が2024年2月で終わっているため、インターネットに公開するこのシステムでは12を使っている。

## サーバーに載せる（本番・テスト）

VPSに載せる手順は [DEPLOY.md](DEPLOY.md) にまとめてある。本番用のDocker構成は `compose.prod.yml` と `docker/prod/` （開発用の `compose.yml` とは別物）。

## 本番に載せるときのチェックリスト

- [ ] `.env` の `APP_ENV=production`、`APP_DEBUG=false`（`true` のままだと、エラー画面に内部の情報が出てしまう）
- [ ] `.env` の `TICKET_RECEPTION_ALWAYS_OPEN=false`
- [ ] `.env` の `SESSION_SECURE_COOKIE=true`（HTTPSで公開する前提）
- [ ] `.env` の `APP_URL` を本番のURL（`https://...`）にする
- [ ] HTTPSで公開する（カメラでのQR読み取りは、HTTPSのページでしか動かない）
- [ ] 外から見える場所は `public/` フォルダだけにする（`.env` が外から見える置き方にしない）
- [ ] `config/ticket.php` の受付時間を、本番の時刻にする
- [ ] `npm run build` でできた `public/build` をサーバーに置く
- [ ] `php artisan migrate --force` と `php artisan staff:create` を実行する
- [ ] テストで発行した整理券を消す（`php artisan migrate:fresh --force` でDBを作り直す。**全データが消える**ので、本番開始前にだけ実行する）
- [ ] `php artisan config:cache` と `php artisan route:cache` を実行する

## 絶対に守ること

- `.env` はコミットしない（DBのパスワードやアプリの鍵が入っている）。`.gitignore` で除外済み。
- パスワード、APIキー、サーバーのログイン情報を、コード・README・Issue・PRに書かない。共有が必要なときはリーダーに直接聞く。
- `main` に直接pushしない。必ずブランチを作ってPull Request（PR）を出す。

