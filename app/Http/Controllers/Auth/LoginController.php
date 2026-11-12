<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    /** 同じニックネーム＋同じIPで、この回数まちがえたら一時的にロックする */
    private const MAX_ATTEMPTS = 5;

    /** ロックする秒数 */
    private const LOCK_SECONDS = 60;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'nickname' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string'],
        ], [
            'nickname.required' => 'ニックネームを入力してください。',
            'password.required' => 'パスワードを入力してください。',
        ]);

        // パスワードの総当たり対策。
        // IPだけで数えると、同じWi-Fiの人をまとめてロックしてしまうので、ニックネームと組にする。
        $key = Str::lower($credentials['nickname']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'nickname' => 'ログインの失敗が続いています。'.RateLimiter::availableIn($key).'秒後にもう一度お試しください。',
            ]);
        }

        if (! Auth::attempt($credentials)) {
            RateLimiter::hit($key, self::LOCK_SECONDS);

            // 「ニックネームが違う」「パスワードが違う」を分けて教えない
            // （どのニックネームが登録済みかを、攻撃者に知られないようにするため）
            throw ValidationException::withMessages([
                'nickname' => 'ニックネームまたはパスワードが違います。',
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        $user = $request->user();

        if ($user->isStaff()) {
            // スタッフは共用の端末で使うので、ログイン状態は保持しない
            return redirect()->route('staff.index');
        }

        // 参加者は、ログアウトするまでログイン状態を保つ（RegisterController と同じ理由）
        Auth::login($user, remember: true);

        return redirect()->route('dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
