#!/bin/sh
# 本番用の docker compose を、決まった設定で実行する。
#   例: docker/prod/compose.sh up -d --build
#       docker/prod/compose.sh logs -f app
# （毎回 -f compose.prod.yml --env-file .env.production と打たなくて済むように）
set -e
cd "$(dirname "$0")/../.."

if [ ! -f .env.production ]; then
    echo ".env.production がありません。.env.production.example をコピーして作ってください（手順は DEPLOY.md）。" >&2
    exit 1
fi

exec docker compose -f compose.prod.yml --env-file .env.production "$@"
