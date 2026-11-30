# syntax=docker/dockerfile:1
#
# 本番用のイメージ（設計図）。開発用の docker/Dockerfile とは別物。
#   app … PHP-FPM（Laravelを動かす）。コードとライブラリは、イメージの中に焼き込む
#   web … Caddy（Webサーバー）。HTTPSの処理と、CSS・JS・画像の配信をして、PHPの処理は app に渡す
#
# 開発用との違い:
#   - コードはPCのフォルダを読むのではなく、イメージの中にコピーする（書き換えるときは、イメージを作り直す）
#   - 開発用のライブラリ（テストの道具など）は入れない
#   - 画面のビルド（npm run build）は、イメージを作るときに1回だけやる

# ---- 共通の土台：PHP-FPM と、必要な拡張 ----
FROM php:8.3-fpm-bookworm AS base
RUN docker-php-ext-install pdo_mysql opcache \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
WORKDIR /var/www/html

# ---- PHPのライブラリ（vendor）----
FROM base AS vendor
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
# 先に composer.json と composer.lock だけをコピーする。
# コードだけ変えたときは、ライブラリの取得をやり直さずに済む（Dockerのキャッシュが効く）。
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts \
    && php artisan package:discover --ansi

# ---- 画面のCSS・JS（public/build）----
FROM node:22-bookworm-slim AS assets
WORKDIR /var/www/html
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
# Tailwind が、Laravelのページ送り（Pagination）の部品のクラス名も読むため（resources/css/app.css の @source）
COPY --from=vendor /var/www/html/vendor/laravel/framework/src/Illuminate/Pagination/resources/views ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views
RUN npm run build

# ---- app：本番で動くPHP-FPM ----
FROM base AS app
COPY docker/prod/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/prod/php-fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY --from=vendor /var/www/html /var/www/html
COPY --from=assets /var/www/html/public/build /var/www/html/public/build
# コードは root のもの（PHPからは読むだけ）。書き込みが必要な場所だけ、PHPを動かすユーザー（www-data）に渡す
RUN chown -R www-data:www-data storage bootstrap/cache
COPY --chmod=755 docker/prod/entrypoint.sh /usr/local/bin/app-entrypoint
ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]

# ---- web：Caddy。public フォルダ（CSS・JS・画像）だけを持つ ----
FROM caddy:2-alpine AS web
COPY --from=app /var/www/html/public /srv/public
COPY docker/prod/caddy/ /etc/caddy/
