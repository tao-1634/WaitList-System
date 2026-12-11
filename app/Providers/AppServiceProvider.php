<?php

namespace App\Providers;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // 開発用のHTTPS（Dockerの https コンテナ）の後ろで動かすときの設定。
        // 設定がなければ、どの中継サーバーも信用しない（Laravelの初期設定のまま）。
        if ($proxies = config('ticket.trusted_proxies')) {
            TrustProxies::at($proxies);
        }
    }
}
