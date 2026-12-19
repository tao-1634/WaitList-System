<?php

namespace App\Models;

use App\Enums\DartsGame;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ダーツのスコア（1回のプレイ）。
 *
 *   PPD（1投あたりの点数） = 獲得した合計点数 ÷ 投げた総ダーツ本数
 *   獲得した合計点数        = スタートの点数（301 / 501） − 残りの点数
 */
class DartScore extends Model
{
    /** 1投で取れる最大の点数（20のトリプル） */
    public const MAX_POINTS_PER_DART = 60;

    /** 1ラウンドで投げる本数 */
    public const DARTS_PER_ROUND = 3;

    /** @var list<string> */
    protected $fillable = [
        'game',
        'darts_thrown',
        'remaining_points',
    ];

    protected function casts(): array
    {
        return [
            'game' => DartsGame::class,
            'darts_thrown' => 'integer',
            'remaining_points' => 'integer',
            'points_scored' => 'integer',
            'ppd' => 'float',
        ];
    }

    protected static function booted(): void
    {
        // 保存するたびに、獲得点数とPPDを計算し直す（入力値を直したときもずれない）
        static::saving(function (DartScore $score) {
            $score->points_scored = self::pointsScored($score->game, $score->remaining_points);
            $score->ppd = self::calculatePpd($score->points_scored, $score->darts_thrown);
        });
    }

    public static function pointsScored(DartsGame $game, int $remainingPoints): int
    {
        return $game->startPoints() - $remainingPoints;
    }

    public static function calculatePpd(int $pointsScored, int $dartsThrown): float
    {
        // 小数第4位まで保存する（画面に出すのは第2位まで）
        return round($pointsScored / $dartsThrown, 4);
    }

    /**
     * ラウンド数。スタッフはラウンド数で入力し、保存は本数（ラウンド数 × 3）。
     * 3で割り切れない本数（ラウンド入力にする前の記録）は、途中のラウンドも1ラウンドと数える（切り上げ）。
     */
    public function rounds(): int
    {
        return (int) ceil($this->darts_thrown / self::DARTS_PER_ROUND);
    }

    /** 1ラウンド（3投）あたりの平均 = PPD × 3 */
    public function perRound(): float
    {
        return $this->ppd * 3;
    }

    /** 上がったかどうか（残りが0） */
    public function finished(): bool
    {
        return $this->remaining_points === 0;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
