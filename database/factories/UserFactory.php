<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * テスト用のユーザーを作る。
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'nickname' => 'user'.fake()->unique()->numberBetween(1, 999999),
            // テスト専用の固定値。本物のアカウントには使わない。
            'password' => static::$password ??= Hash::make('password'),
        ];
    }

    /** 店舗スタッフにする */
    public function staff(): static
    {
        return $this->afterMaking(function (User $user) {
            $user->role = UserRole::Staff;
        });
    }
}
