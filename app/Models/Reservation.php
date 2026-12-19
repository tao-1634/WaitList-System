<?php

namespace App\Models;

use App\Enums\GameType;
use App\Enums\ReservationStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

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
            'status' => ReservationStatus::class,
            'party_size' => 'integer',
            'called_at' => 'datetime',
            'arrived_at' => 'datetime',
            'held_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'table_no' => 'integer',
            'entry_fee' => 'integer',
            'extended_at' => 'datetime',
            'extension_fee' => 'integer',
            'checked_out_at' => 'datetime',
            'member_checked_out_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** 同行者用QRコードに入れる文字列は、表示するとき以外に使わないので、配列やJSONにしたときは隠す */
    protected $hidden = ['invite_token'];

    protected static function booted(): void
    {
        // 整理券を発行するときに、同行者用QRコードの中身（推測できないランダムな文字列）を作る
        static::creating(function (Reservation $reservation) {
            $reservation->invite_token ??= Str::random(40);
        });
    }

    /** 代表者（整理券を受け取った人） */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** 同行者（同行者用QRコードを読んで、この整理券に参加した人） */
    public function companions(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'reservation_companions')->withTimestamps()->orderByPivot('id');
    }

    /** 入店してから、この分数のあいだだけ「人数を1人減らす」を使える（入店直後の訂正だけにして、押しまちがいを防ぐ） */
    public const REDUCE_PARTY_MINUTES = 5;

    /**
     * 店舗画面で「人数を1人減らす」を使えない理由（状態だけで決まるもの）。使えるときは null。
     * 店舗画面（ボタンを出すか）と、実際に減らす処理（ReservationService::reduceParty）の両方が、同じ判定を使う。
     *
     * 使えるのは、呼び出し中・到着済み（台待ち）と、入店から REDUCE_PARTY_MINUTES 分以内（延長前）だけ。
     * 人数の下限（代表者＋登録済みの同行者）は、ここでは見ない。
     */
    public function reducePartyBlockedReason(): ?string
    {
        if ($this->extended_at !== null) {
            return '延長したあとは、人数を減らせません。';
        }

        return $this->editWindowBlockedReason('人数を減らせません');
    }

    /**
     * 同行者を組から外せない理由（代表者が「外す」、同行者が自分で「抜ける」）。外せるときは null。
     * 外せるのは、入店から REDUCE_PARTY_MINUTES 分以内まで（それより後は外せない）。
     * 順番待ちのあいだも外せる（まちがえて参加した人が、呼ばれるまで自分の整理券を受け取れなくならないように）。
     * スタッフが店舗画面で組の1人を「退店」にする操作（先に帰った人）は、ここでは制限しない。
     *
     * @param  string  $action  理由の文の後ろ（例：「同行者を外せません」）
     */
    public function companionRemovalBlockedReason(string $action = '同行者を外せません'): ?string
    {
        if ($this->status === ReservationStatus::Reserved) {
            return null;
        }

        return $this->editWindowBlockedReason($action);
    }

    /**
     * 組の人数・顔ぶれを変えられる時間（呼び出し中・到着済み・入店から5分以内）かどうか。変えられないときは理由。
     */
    private function editWindowBlockedReason(string $action): ?string
    {
        return match ($this->status) {
            ReservationStatus::Calling, ReservationStatus::Arrived => null,
            ReservationStatus::Entering => $this->reducePartyDeadline()?->isFuture()
                ? null
                : '入店から'.self::REDUCE_PARTY_MINUTES."分を過ぎたため、{$action}。",
            ReservationStatus::Reserved => "呼び出されるまでは、{$action}。",
            default => '終わった整理券です。',
        };
    }

    /** 組の人数のうち、同行者登録していない人数（代表者と登録済みの同行者を除いた分） */
    public function unregisteredCount(): int
    {
        return max(0, $this->party_size - 1 - $this->companions->count());
    }

    /** 入店済みの組が「人数を1人減らす」を使える期限（入店日時 ＋ 5分）。入店前は null。 */
    public function reducePartyDeadline(): ?CarbonInterface
    {
        return $this->checked_in_at?->copy()->addMinutes(self::REDUCE_PARTY_MINUTES);
    }

    /** 同行者として参加できる人数の上限（代表者を除いた人数） */
    public function companionLimit(): int
    {
        return max(0, $this->party_size - 1);
    }

    /**
     * ステータスを変えるときは、必ずこのメソッドを通す。
     * UNIQUE制約用の列（active_user_id。マイグレーション参照）を、ステータスと一緒に更新するため。
     */
    public function applyStatus(ReservationStatus $status): void
    {
        $this->status = $status;
        $this->active_user_id = $status->isActive() ? $this->user_id : null;
    }

    /** 台の表示名（例：「台2」）。台が決まっていなければ null。整理番号（「12番」）と見まちがえないように「台」を先に書く */
    public function tableLabel(): ?string
    {
        return $this->table_no === null ? null : "台{$this->table_no}";
    }

    /** スタッフが呼び出しを保留した整理券か（順番待ちに戻って、最優先で待っている） */
    public function isHeld(): bool
    {
        return $this->status === ReservationStatus::Reserved && $this->held_at !== null;
    }

    /**
     * 入店のときに受け取る料金（円）＝ 組の人数 × 1人あたりの金額。料金のないゲームなら null。
     * 入店したあとは、そのときに記録した金額（entry_fee）を見ること。
     */
    public function entryFeeQuote(): ?int
    {
        $perPerson = $this->game_type->entryFeePerPerson();

        return $perPerson === null ? null : $perPerson * $this->party_size;
    }

    /**
     * 参加者の画面に出す「1人あたりの入店料金」（円）。料金がなければ null。
     * 記録した入店料金（entry_fee）÷ 人数。入店のあとで設定を変えても、受け取った金額から出す。
     *
     * 入店のあとに途中退店があると、人数（party_size）は減るが、受け取った料金は入店したときの人数分のまま。
     * 割ると1人あたりがずれるので、そのときは null（1人あたりを出さない）。
     */
    public function paidFeePerPerson(): ?int
    {
        $fee = $this->entry_fee ?? $this->entryFeeQuote();
        if ($fee === null) {
            return null;
        }

        if ($this->entry_fee !== null && $this->checked_in_at !== null
            && $this->member_checked_out_at !== null && $this->member_checked_out_at->gt($this->checked_in_at)) {
            return null;
        }

        return intdiv($fee, max(1, $this->party_size));
    }

    /**
     * 延長したときの追加料金（円）＝ 組の人数 × 1人あたりの金額。延長できないゲームなら null。
     * 延長したあとは、そのときに記録した金額（extension_fee）を見ること。
     */
    public function extensionFeeQuote(): ?int
    {
        $perPerson = $this->game_type->extensionFeePerPerson();

        return $perPerson === null ? null : $perPerson * $this->party_size;
    }

    /**
     * プレイの終了予定（入店日時 ＋ 1回のプレイ時間）。
     * プレイ時間が決まっていないゲームや、まだ入店していないときは null。
     */
    public function playEndsAt(): ?CarbonInterface
    {
        $minutes = $this->game_type->playMinutes();

        if ($minutes === null || $this->checked_in_at === null) {
            return null;
        }

        return $this->checked_in_at->copy()->addMinutes($minutes);
    }

    /**
     * 呼び出しの期限（called_at ＋ 30分）。呼び出し中でなければ null。
     * 到着済み（arrived）になったら期限は止まるので、これも null。
     */
    public function callDeadline(): ?CarbonInterface
    {
        if ($this->status !== ReservationStatus::Calling || $this->called_at === null) {
            return null;
        }

        return $this->called_at->copy()->addMinutes((int) config('ticket.call_timeout_minutes'));
    }
}
