<?php

use App\Http\Middleware\EnsureGuestRole;
use App\Http\Middleware\EnsureStaff;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

/*
 * Laravel 11 以降は app/Http/Kernel.php がなくなり、
 * ミドルウェアの登録はこのファイルの withMiddleware() に書く。
 */
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // ルートで ->middleware('staff') のように短い名前で使えるようにする
        $middleware->alias([
            'staff' => EnsureStaff::class,
            'guest.role' => EnsureGuestRole::class,
        ]);

        // ログインしていない人が、ログインが必要なページを開いたときの移動先。
        // 同行者用QRコードを読んだ人は、まだアカウントがないことが多いので、アカウント作成へ。
        // （どちらの画面からでも、作成・ログインのあとで元のページに戻る）
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->routeIs('companions.show') ? route('register') : route('login')
        );

        // ログイン済みの人がログイン画面などを開いたときの移動先
        $middleware->redirectUsersTo(
            fn (Request $request) => $request->user()?->isStaff() ? route('staff.index') : route('dashboard')
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
