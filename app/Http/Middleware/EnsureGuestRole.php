<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 参加者用の画面。スタッフのアカウントで開いたときは、店舗画面へ移動させる。
 */
class EnsureGuestRole
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isStaff()) {
            return redirect()->route('staff.index');
        }

        return $next($request);
    }
}
