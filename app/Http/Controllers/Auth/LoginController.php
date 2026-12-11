<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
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
        // IPだけで数えると、同じWi-Fiの人をまとめてロックしてしまうので、アカウントと組にする。
        $key = $this->throttleKey($credentials['nickname'], $request);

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

        // ログインする前に開こうとしていたページ（同行者用QRコードのページなど）があれば、そこへ戻す。
        // 戻り先は、ログインが必要なページを開いたときにLaravelが覚えたもの（このサイトの中のURLだけ）。
        return redirect()->intended(route('dashboard'));
    }

    /**
     * 失敗の回数を数えるときの「名札」。同じ名札の失敗が5回たまるとロックする。
     *
     * 入力された文字そのものではなく、「DBで見つかったアカウント」で数える。
     * MySQLは、大文字と小文字・全角と半角・ひらがなとカタカナなどを同じ文字として照合する
     * （照合順序 utf8mb4_unicode_ci）。つまり staff01 のアカウントには、ｓｔａｆｆ０１ や STAFF01 でもログインできる。
     * 入力された文字で数えると、書き方を変えるたびに別の名札になり、5回ずつ試せてしまう。
     */
    private function throttleKey(string $nickname, Request $request): string
    {
        // ログインのときと同じ条件（nickname = 入力）で探すので、DBが「同じ」と見なす書き方は、同じアカウントに行き着く
        $userId = User::query()->where('nickname', $nickname)->value('id');

        $target = $userId !== null
            ? "user:{$userId}"
            // 存在しないニックネームは、守るアカウントがないので、入力された文字で数える
            : 'name:'.Str::lower($nickname);

        return "login|{$target}|{$request->ip()}";
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
