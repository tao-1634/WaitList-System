<?php

namespace App\Models;

use App\Enums\GameType;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Collection;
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

    /**
     * まだ終わっていない予約。自分が代表者として受け取ったもの。
     * ゲームごとに1枚まで（ダーツとミニゲームを1枚ずつ、のように同時に持てる）。
     */
    public function activeReservations(): HasMany
    {
        return $this->hasMany(Reservation::class, 'active_user_id');
    }

    /** 同行者として参加した整理券（終わったものも含む） */
    public function companionOf(): BelongsToMany
    {
        return $this->belongsToMany(Reservation::class, 'reservation_companions')->withTimestamps();
    }

    /**
     * 同行者として参加している、まだ終わっていない整理券（ゲームごとに1つまで）。
     * 終わっていない整理券には active_user_id が入っている（Reservation::applyStatus 参照）ので、それで見分ける。
     */
    public function activeGroups(): BelongsToMany
    {
        return $this->companionOf()->whereNotNull('reservations.active_user_id');
    }

    /**
     * いま関わっている整理券。代表者として持っている整理券と、同行者として参加している整理券。
     * 呼び出し中・到着済みのものを先に、あとはゲームの並び順（GameType の case の順）。
     * マイページの表示や、呼び出しのお知らせに使う。
     *
     * @return Collection<int, Reservation>
     */
    public function currentTickets(): Collection
    {
        $gameOrder = array_flip(array_map(fn (GameType $game) => $game->value, GameType::cases()));
        $urgent = [ReservationStatus::Calling, ReservationStatus::Arrived];

        return $this->activeReservations()->get()
            ->concat($this->activeGroups()->get())
            ->sortBy(fn (Reservation $r) => [in_array($r->status, $urgent, true) ? 0 : 1, $gameOrder[$r->game_type->value]])
            ->values();
    }

    /**
     * いま関わっている整理券を1つ。ゲームを指定すると、そのゲームの整理券（代表者でも同行者でも）。
     * 指定しないと、currentTickets() の先頭（呼び出し中のものがあれば、それ）。
     */
    public function currentTicket(?GameType $game = null): ?Reservation
    {
        if ($game === null) {
            return $this->currentTickets()->first();
        }

        return $this->activeReservations()->where('game_type', $game)->first()
            ?? $this->activeGroups()->where('reservations.game_type', $game)->first();
    }
}
