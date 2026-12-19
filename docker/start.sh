#!/bin/sh
# コンテナが起動するたびに実行される。
# 足りないものだけを準備してから、開発サーバーを立ち上げる。
# 2回目以降は、準備がほぼスキップされるのですぐ起動する。

set -e

# 1. PHPのライブラリ（vendor フォルダ）
if [ ! -f vendor/autoload.php ]; then
    echo "==> composer install（初回は数分かかります）"
    composer install --no-interaction --prefer-dist
fi

# 2. アプリの鍵（APP_KEY）。.env が空欄のときだけ作る。
if ! grep -q '^APP_KEY=base64:' .env; then
    echo "==> アプリの鍵を作成"
    php artisan key:generate --force
fi

# 3. 画面用のCSSとJavaScript（public/build フォルダ）
if [ ! -f public/build/manifest.json ]; then
    echo "==> npm install と npm run build（初回は数分かかります）"
    npm install --no-audit --no-fund
    npm run build
fi

# 4. テーブルを作る（すでにあるものは何もしない）
echo "==> php artisan migrate"
php artisan migrate --force

echo ""
echo "==> 準備ができました。ブラウザで http://localhost:8000 を開いてください。"
echo ""

# --host=0.0.0.0 … コンテナの外（自分のPCのブラウザ）からの接続を受け付ける
# --no-reload    … 複数のリクエストを同時にさばけるようにする（PHP_CLI_SERVER_WORKERS を有効にする）。
#                   そのかわり、.env を書き換えたときはコンテナの再起動が必要。
exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload
