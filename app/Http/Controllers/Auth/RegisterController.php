<?php

namespace App\Http\Controllers\Auth;

use App\Enums\GameType;
use App\Exceptions\TicketException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ReceptionHours;
use App\Services\ReservationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * アカウント登録。来店時に、登録と同時に整理券を発行する。
 */
class RegisterController extends Controller
{
    public function create(ReceptionHours $reception): View
    {
        return view('auth.register', [
            'games' => GameType::cases(),
            'maxPartySize' => (int) config('ticket.max_party_size'),
            'isOpen' => $reception->isOpen(),
            'receptionLabels' => $reception->labels(),
        ]);
    }

    public function store(Request $request, ReservationService $reservations): RedirectResponse
    {
        $data = $request->validate([
            // 文字・数字・_ - だけを許可する（記号や空白でのいたずらを防ぐ）
            'nickname' => ['required', 'string', 'max:20', 'regex:/\A[\p{L}\p{N}_\-]+\z/u', 'unique:users,nickname'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'game_type' => ['required', Rule::enum(GameType::class)],
            'party_size' => ['required', 'integer', 'between:1,'.config('ticket.max_party_size')],
        ], [
            'nickname.required' => 'ニックネームを入力してください。',
            'nickname.max' => 'ニックネームは20文字以内で入力してください。',
            'nickname.regex' => 'ニックネームに使えるのは、文字・数字・「_」「-」です。',
            'nickname.unique' => 'このニックネームはすでに使われています。',
            'password.required' => 'パスワードを入力してください。',
            'password.confirmed' => '確認用のパスワードが一致しません。',
            'password.min' => 'パスワードは8文字以上で入力してください。',
            'game_type' => 'ゲームを選んでください。',
            'party_size' => '人数を選んでください。',
        ]);

        try {
            // アカウント作成と整理券の発行を1つのトランザクションにまとめる。
            // 整理券が発行できなかったとき（受付時間外など）は、アカウントも作られない。
            $user = DB::transaction(function () use ($data, $reservations) {
                $user = User::create([
                    'nickname' => $data['nickname'],
                    'password' => $data['password'], // モデルの casts で自動的にハッシュ化される
                ]);

                $reservations->create($user, GameType::from($data['game_type']), (int) $data['party_size']);

                return $user;
            });
        } catch (TicketException $e) {
            return back()->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['ticket' => $e->getMessage()]);
        }

        // remember: true = ブラウザを閉じたり時間がたったりしても、ログイン状態を保つ。
        // 待っているあいだにログアウトされて、整理券が見られなくなるのを防ぐ。
        Auth::login($user, remember: true);
        // ログイン前後でセッションIDを変える（セッション固定攻撃の対策）
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('status', '整理券を発行しました。');
    }
}
