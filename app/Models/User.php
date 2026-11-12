<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /**
     * フォームから一括で入れてよい列。
     * role と qr_token は入れない（利用者が勝手にスタッフになれないようにするため）。
     *
     * @var list<string>
     */
    protected $fillable = [
        'nickname',
        'password',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
        'qr_token',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'role' => 'guest',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed', // 保存するときに自動でハッシュ化される
            'role' => UserRole::class,
        ];
    }

    protected static function booted(): void
    {
        // アカウントを作るときに、会員証QR用のランダムな文字列を発行する
        static::creating(function (User $user) {
            $user->qr_token ??= Str::random(40);
        });
    }

    public function isStaff(): bool
    {
        return $this->role === UserRole::Staff;
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /** まだ終わっていない予約（あっても1件だけ） */
    public function activeReservation(): HasOne
    {
        return $this->hasOne(Reservation::class, 'active_user_id');
    }
}
