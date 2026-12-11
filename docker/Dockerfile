# 開発用のコンテナ（設計図）。PHP・Composer・Node.js を1つにまとめている。
# 本番（レンタルサーバー）では使わない。

FROM php:8.3-cli-bookworm

# Laravelに必要なもの:
#   pdo_mysql … MySQLにつなぐためのPHP拡張
#   zip/unzip/git … Composerがライブラリを取ってくるときに使う
#   opcache   … PHPを速くする拡張（設定は docker/php.ini）
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev \
    && docker-php-ext-install pdo_mysql zip opcache \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini

# Composer（PHPのライブラリ管理ツール）を、公式イメージからコピーする
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Node.js と npm（Tailwind CSS のビルドに使う）を、公式イメージからコピーする
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

# PCのフォルダをそのまま使うので、Gitの「所有者が違う」という警告を止めておく
RUN git config --system --add safe.directory /var/www/html

WORKDIR /var/www/html

EXPOSE 8000

# 起動時の準備と、開発サーバーの起動（中身は docker/start.sh）
CMD ["sh", "docker/start.sh"]
