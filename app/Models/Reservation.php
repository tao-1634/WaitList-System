<?php

namespace App\Models;

use App\Enums\GameType;
use App\Enums\ReservationStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reservation extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'game_type',
        'party_size',
    ];

    protected function casts(): array
    {
        return [
            'game_type' => GameType::class,
            'calling_game' => GameType::class,
            'status' => ReservationStatus::class,
            'party_size' => 'integer',
            'called_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * ステータスを変えるときは、必ずこのメソッドを通す。
     * UNIQUE制約用の2つの列（マイグレーション参照）を、ステータスと一緒に更新するため。
     */
    public function applyStatus(ReservationStatus $status): void
    {
        $this->status = $status;
        $this->active_user_id = $status->isActive() ? $this->user_id : null;
        $this->calling_game = $status === ReservationStatus::Calling ? $this->game_type : null;
    }

    /** 呼び出しの期限（called_at ＋ 30分）。呼び出し中でなければ null。 */
    public function callDeadline(): ?CarbonInterface
    {
        if ($this->status !== ReservationStatus::Calling || $this->called_at === null) {
            return null;
        }

        return $this->called_at->copy()->addMinutes((int) config('ticket.call_timeout_minutes'));
    }
}
