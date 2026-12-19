<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * 店舗スタッフのアカウントを作る。
 *
 *   php artisan staff:create
 *
 * パスワードはコマンドの引数にせず、その場で入力する
 * （引数にすると、シェルの履歴にパスワードが残ってしまうため）。
 */
class CreateStaff extends Command
{
    protected $signature = 'staff:create';

    protected $description = '店舗スタッフのアカウントを作成する';

    public function handle(): int
    {
        $nickname = (string) $this->ask('スタッフのニックネーム（ログインID）');
        $password = (string) $this->secret('パスワード（12文字以上。入力しても画面には表示されません）');
        $confirmation = (string) $this->secret('パスワード（確認）');

        $validator = Validator::make(
            ['nickname' => $nickname, 'password' => $password, 'password_confirmation' => $confirmation],
            [
                'nickname' => ['required', 'string', 'max:20', 'regex:/\A[\p{L}\p{N}_\-]+\z/u', 'unique:users,nickname'],
                // 管理者のアカウントなので、参加者より長いパスワードを必須にする
                'password' => ['required', 'confirmed', Password::min(12)],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = new User(['nickname' => $nickname, 'password' => $password]);
        $user->role = UserRole::Staff;
        $user->save();

        $this->info("スタッフアカウント「{$nickname}」を作成しました。");

        return self::SUCCESS;
    }
}
