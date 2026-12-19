#!/bin/sh
# app コンテナが起動するたびに実行される。準備をしてから、PHP-FPM を動かす。
set -e
cd /var/www/html

# artisan は、PHPを動かすユーザー（www-data）で実行する。
# root で実行すると、ログなどのファイルが root のものになり、あとで www-data が書き込めなくなるため。
artisan() {
    setpriv --reuid=www-data --regid=www-data --init-groups php artisan "$@"
}

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY が空です。.env.production に設定してください（手順は DEPLOY.md）。" >&2
    exit 1
fi

# テーブルを作る・変える（すでに済んでいるものは何もしない）
artisan migrate --force

# 設定・ルート・画面を、あらかじめ変換して保存しておく（毎回の処理が速くなる）。
# 設定は、この時点の環境変数（.env.production）から作られる。
artisan config:cache
artisan route:cache
artisan view:cache

exec "$@"
