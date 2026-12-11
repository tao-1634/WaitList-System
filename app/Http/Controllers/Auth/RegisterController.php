<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * アカウント登録。
 * ここではアカウントを作るだけ。整理券の発行は、ログイン後のマイページで行う
 * （ランキングに載るために、整理券を取らない同じ組の人もアカウントを作るため）。
 */
class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            // 文字・数字・_ - だけを許可する（記号や空白でのいたずらを防ぐ）
            'nickname' => ['required', 'string', 'max:20', 'regex:/\A[\p{L}\p{N}_\-]+\z/u', 'unique:users,nickname'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'nickname.required' => 'ニックネームを入力してください。',
            'nickname.max' => 'ニックネームは20文字以内で入力してください。',
            'nickname.regex' => 'ニックネームに使えるのは、文字・数字・「_」「-」です。',
            'nickname.unique' => 'このニックネームはすでに使われています。',
            'password.required' => 'パスワードを入力してください。',
            'password.confirmed' => '確認用のパスワードが一致しません。',
            'password.min' => 'パスワードは8文字以上で入力してください。',
        ]);

        $user = User::create([
            'nickname' => $data['nickname'],
            'password' => $data['password'], // モデルの casts で自動的にハッシュ化される
        ]);

        // remember: true = ブラウザを閉じたり時間がたったりしても、ログイン状態を保つ。
        // 待っているあいだにログアウトされて、整理券が見られなくなるのを防ぐ。
        Auth::login($user, remember: true);
        // ログイン前後でセッションIDを変える（セッション固定攻撃の対策）
        $request->session()->regenerate();

        // アカウントを作る前に開こうとしていたページ（同行者用QRコードのページなど）があれば、そこへ戻す
        return redirect()->intended(route('dashboard'))->with('status', 'アカウントを作成しました。');
    }
}
