<?php

namespace App\Services;

use App\Enums\GameType;
use App\Enums\ReservationStatus;
use App\Exceptions\TicketException;
use App\Models\Reservation;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 整理券のルールをまとめたクラス。
 * ステータスを変える処理は、コントローラに直接書かず、必ずここを通す。
 *
 * 同時実行（2人が同時にボタンを押す）への備え:
 *   - 1アカウント1予約 … トランザクション＋行ロック。すり抜けても、DBのUNIQUE制約（active_user_id）が止める
 *   - 台数を超えて入店させない … そのゲームの「終わっていない予約」をまとめてロックしてから数える（lockLane）
 */
class ReservationService
{
    /** 行ロックどうしがぶつかった（デッドロック）ときに、やり直す回数 */
    private const ATTEMPTS = 3;

    public function __construct(private readonly ReceptionHours $reception) {}

    /**
     * 呼び出しから30分を過ぎても来店がない予約を、不在（absence）にする。
     *
     * cronは使わない。画面の表示や操作の前にこのメソッドを呼ぶことで、
     * 「DBに記録した called_at」と「今の時刻」を比べて、その場で更新する。
     *
     * 対象は calling だけ。来店して台を待っている人（arrived）は、期限が止まっているので対象外。
     *
     * @return int 不在にした件数
     */
    public function expireOverdueCalls(): int
    {
        $limit = now()->subMinutes((int) config('ticket.call_timeout_minutes'));

        // 1つのUPDATE文なので、同時に走っても二重に処理されない
        return Reservation::query()
            ->where('status', ReservationStatus::Calling)
            ->where('called_at', '<=', $limit)
            ->update([
                'status' => ReservationStatus::Absence,
                'active_user_id' => null,
                'cancelled_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /**
     * 整理券を発行する。
     */
    public function create(User $user, GameType $game, int $partySize): Reservation
    {
        if (! $this->reception->isOpen()) {
            throw new TicketException('ただいま受付時間外です。');
        }

        $max = (int) config('ticket.max_party_size');
        if ($partySize < 1 || $partySize > $max) {
            throw new TicketException("人数は1〜{$max}人で指定してください。");
        }

        $alreadyHas = 'すでに整理券をお持ちです。';

        return $this->guardUnique($alreadyHas, fn () => DB::transaction(function () use ($user, $game, $partySize, $alreadyHas) {
            $this->expireOverdueCalls();

            // 同じアカウントからの同時リクエストを、ここで1つずつに並ばせる
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if (Reservation::query()->where('active_user_id', $user->getKey())->exists()) {
                throw new TicketException($alreadyHas);
            }

            $reservation = new Reservation(['game_type' => $game, 'party_size' => $partySize]);
            $reservation->user()->associate($user);
            $reservation->applyStatus(ReservationStatus::Reserved);
            $reservation->save();

            return $reservation;
        }));
    }

    /**
     * 本人による取り消し。入店する前（順番待ち・呼び出し中・到着済み）ならできる。
     */
    public function cancel(User $user): Reservation
    {
        return DB::transaction(function () use ($user) {
            $this->expireOverdueCalls();

            $reservation = Reservation::query()
                ->where('active_user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if ($reservation === null) {
                throw new TicketException('取り消せる整理券がありません。');
            }

            if ($reservation->status === ReservationStatus::Entering) {
                throw new TicketException('入店後は取り消せません。');
            }

            $reservation->applyStatus(ReservationStatus::Cancel);
            $reservation->cancelled_at = now();
            $reservation->save();

            return $reservation;
        });
    }

    /**
     * 店舗の「次のお客様を呼び出す」。そのゲームの待ち行列の先頭を calling にする。
     *
     * 先に呼び出したお客様がまだ来ていなくても、空いている台があれば次を呼び出せる
     * （30分待つあいだ、台を空けたままにしないため）。
     * 呼び出せない条件は callBlockedReason() にまとめてある。
     */
    public function callNext(GameType $game): Reservation
    {
        return DB::transaction(function () use ($game) {
            $this->expireOverdueCalls();

            $lane = $this->lockLane($game);

            $reason = $this->callBlockedReason(
                tables: $game->tables(),
                playing: $lane->where('status', ReservationStatus::Entering)->count(),
                arrived: $lane->where('status', ReservationStatus::Arrived)->count(),
                waiting: $lane->where('status', ReservationStatus::Reserved)->count(),
            );

            if ($reason !== null) {
                throw new TicketException("{$game->label()}：{$reason}");
            }

            // $lane は整理番号の小さい順に並んでいるので、最初に見つかった順番待ちが先頭
            /** @var Reservation $next */
            $next = $lane->firstWhere('status', ReservationStatus::Reserved);
            $next->applyStatus(ReservationStatus::Calling);
            $next->called_at = now();
            $next->save();

            return $next;
        }, self::ATTEMPTS);
    }

    /**
     * 入店照合。会員証QRの中身（ランダムな文字列）か、整理番号（数字）を受け取る。
     * 呼び出されている本人だけが通る。それ以外はエラーにして、DBは変更しない。
     *
     * 結果は2通り（戻り値の status で見分ける）:
     *   - entering … 台が空いていたので、入店した
     *   - arrived  … 満台だった。到着を記録して、30分の期限を止めた。台が空いたら優先して入店できる
     */
    public function checkIn(string $code): Reservation
    {
        $code = trim($code);

        return DB::transaction(function () use ($code) {
            $this->expireOverdueCalls();

            $notCalled = '呼び出し中ではありません。';

            // まず、どのゲームの予約かを調べる（ここではロックしない）
            $found = $this->findForCheckIn($code);
            if ($found === null) {
                throw new TicketException($notCalled);
            }

            // そのゲームの予約をまとめてロックしてから、最新の状態で判定する
            $lane = $this->lockLane($found->game_type);
            $reservation = $lane->firstWhere('id', $found->getKey());

            if ($reservation === null || ! in_array($reservation->status, [ReservationStatus::Calling, ReservationStatus::Arrived], true)) {
                throw new TicketException($notCalled);
            }

            return $this->admit($reservation, $lane);
        }, self::ATTEMPTS);
    }

    /**
     * 到着済み（台待ち）のお客様を、入店させる。店舗画面の「入店させる」ボタン用。
     * 台が空いていないとき、先に到着したお客様がまだ待っているときは、エラーにする。
     */
    public function enter(Reservation $reservation): Reservation
    {
        return DB::transaction(function () use ($reservation) {
            $this->expireOverdueCalls();

            $lane = $this->lockLane($reservation->game_type);
            $fresh = $lane->firstWhere('id', $reservation->getKey());

            if ($fresh === null || $fresh->status !== ReservationStatus::Arrived) {
                throw new TicketException('到着済みのお客様ではありません。');
            }

            $this->admit($fresh, $lane);

            if ($fresh->status !== ReservationStatus::Entering) {
                $full = $lane->where('status', ReservationStatus::Entering)->count() >= $fresh->game_type->tables();

                throw new TicketException($full
                    ? '満台です。「退店」を押してから、入店させてください。'
                    : '先に到着したお客様を、先に入店させてください。');
            }

            return $fresh;
        }, self::ATTEMPTS);
    }

    /**
     * 退店処理（プレイ終了）。
     */
    public function checkOut(Reservation $reservation): Reservation
    {
        return $this->transition(
            $reservation,
            from: [ReservationStatus::Entering],
            to: ReservationStatus::Leaving,
            timestamp: 'checked_out_at',
            error: 'プレイ中のお客様ではありません。',
        );
    }

    /**
     * 店舗が手動で不在にする（30分を待たずに取り消したいとき。到着済みの人が帰ってしまったときも使う）。
     */
    public function markAbsent(Reservation $reservation): Reservation
    {
        return $this->transition(
            $reservation,
            from: [ReservationStatus::Calling, ReservationStatus::Arrived],
            to: ReservationStatus::Absence,
            timestamp: 'cancelled_at',
            error: '呼び出し中のお客様ではありません。',
        );
    }

    /**
     * 自分より前に待っている組数（同じゲームの中で）。
     */
    public function waitingAhead(Reservation $reservation): int
    {
        return Reservation::query()
            ->where('game_type', $reservation->game_type)
            ->where('status', ReservationStatus::Reserved)
            ->where('id', '<', $reservation->getKey())
            ->count();
    }

    /**
     * 店舗画面に出す、ゲームごとの状況。
     *
     * @return Collection<int, array{game: GameType, tables: int, calling: Collection<int, Reservation>, arrived: Collection<int, Reservation>, playing: Collection<int, Reservation>, waiting: Collection<int, Reservation>, free: int, canCall: bool, blockedReason: ?string}>
     */
    public function board(): Collection
    {
        $this->expireOverdueCalls();

        $active = Reservation::query()
            ->with('user:id,nickname')
            ->whereNotNull('active_user_id')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Reservation $r) => $r->game_type->value);

        return collect(GameType::cases())->map(function (GameType $game) use ($active) {
            $rows = $active->get($game->value, collect());
            $calling = $rows->where('status', ReservationStatus::Calling)->values();
            $arrived = $this->inArrivalOrder($rows->where('status', ReservationStatus::Arrived));
            $playing = $rows->where('status', ReservationStatus::Entering)->values();
            $waiting = $rows->where('status', ReservationStatus::Reserved)->values();

            $tables = $game->tables();

            // 「次を呼び出す」が押せない理由。押せるときは null。
            // 理由を画面に出して、スタッフが「なぜ押せないのか」で迷わないようにする。
            $blockedReason = $this->callBlockedReason($tables, $playing->count(), $arrived->count(), $waiting->count());

            return [
                'game' => $game,
                'tables' => $tables,
                // まだ来ていないお客様（何組いてもよい）
                'calling' => $calling,
                // 来店したが満台だったお客様。到着が早い順。上から「空き」の数だけ入店させられる
                'arrived' => $arrived,
                'playing' => $playing,
                'waiting' => $waiting,
                // 空いている台数
                'free' => max(0, $tables - $playing->count()),
                'canCall' => $blockedReason === null,
                'blockedReason' => $blockedReason,
            ];
        });
    }

    /**
     * 「次のお客様を呼び出す」ができない理由。できるときは null。
     * 実際の呼び出し（callNext）と、画面のボタン（board）の両方が、同じ判定を使う。
     *
     * 呼び出し中でまだ来ていないお客様（calling）が何組いても、呼び出しは止めない。
     */
    private function callBlockedReason(int $tables, int $playing, int $arrived, int $waiting): ?string
    {
        return match (true) {
            $playing >= $tables => '満台です。「退店」を押すと、次のお客様を呼び出せます。',
            // 空いた台は、先に到着して待っているお客様のもの
            $playing + $arrived >= $tables => '到着済みのお客様を、先に入店させてください。',
            $waiting === 0 => '順番待ちのお客様がいません。',
            default => null,
        };
    }

    /**
     * 台が空いていれば入店（entering）にする。空いていなければ、到着済み（arrived）にして待ってもらう。
     *
     * 「空いている」の数え方: 台数 − プレイ中の組数 − 自分より先に到着して待っている組数。
     * 先に到着した人がいるあいだは、あとから来た人は入れない（到着した順に入店する）。
     *
     * @param  Collection<int, Reservation>  $lane  lockLane() でロック済みの、同じゲームの予約
     */
    private function admit(Reservation $reservation, Collection $lane): Reservation
    {
        $playing = $lane->where('status', ReservationStatus::Entering)->count();

        $arrived = $this->inArrivalOrder($lane->where('status', ReservationStatus::Arrived));
        $position = $arrived->search(fn (Reservation $r) => $r->is($reservation));
        // 自分がすでに到着済みなら、自分より前の人数。今来たところなら、到着済みの全員が自分より先。
        $ahead = $position === false ? $arrived->count() : $position;

        if ($playing + $ahead < $reservation->game_type->tables()) {
            $reservation->applyStatus(ReservationStatus::Entering);
            $reservation->checked_in_at = now();
        } elseif ($reservation->status === ReservationStatus::Calling) {
            $reservation->applyStatus(ReservationStatus::Arrived);
            $reservation->arrived_at = now();
        }

        $reservation->save();

        return $reservation;
    }

    /**
     * 到着が早い順に並べる（同じ秒に到着したら、整理番号の小さい順）。
     *
     * @param  Collection<int, Reservation>  $reservations
     * @return Collection<int, Reservation>
     */
    private function inArrivalOrder(Collection $reservations): Collection
    {
        return $reservations
            ->sortBy(fn (Reservation $r) => [$r->arrived_at?->getTimestamp(), $r->getKey()])
            ->values();
    }

    /**
     * あるゲームの「終わっていない予約」を、まとめてロックして読み込む（整理番号の小さい順）。
     *
     * 「台が空いているか」は、プレイ中や到着済みの組数を数えて決める。
     * 数えてから更新するまでのあいだに、別の端末の操作が割り込むと、台数を超えて入店させてしまう。
     * 先にまとめてロックしておけば、ほかの操作はこちらが終わるまで待たされる。
     *
     * @return Collection<int, Reservation>
     */
    private function lockLane(GameType $game): Collection
    {
        return Reservation::query()
            ->with('user:id,nickname')
            ->where('game_type', $game)
            ->whereNotNull('active_user_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * 読み取った文字列から予約を探す。数字だけなら整理番号、それ以外は会員証QRとして扱う。
     */
    private function findForCheckIn(string $code): ?Reservation
    {
        if ($code === '') {
            return null;
        }

        if (preg_match('/\A[0-9]{1,9}\z/', $code) === 1) {
            return Reservation::query()->find((int) $code);
        }

        $user = User::query()->where('qr_token', $code)->first();
        if ($user === null) {
            return null;
        }

        return Reservation::query()->where('active_user_id', $user->getKey())->first();
    }

    /**
     * 「from のどれかの状態なら to に進める」という単純な遷移。
     *
     * @param  list<ReservationStatus>  $from
     */
    private function transition(
        Reservation $reservation,
        array $from,
        ReservationStatus $to,
        string $timestamp,
        string $error,
    ): Reservation {
        return DB::transaction(function () use ($reservation, $from, $to, $timestamp, $error) {
            $this->expireOverdueCalls();

            // 画面に出ていた情報は古いかもしれないので、ロックを取ってDBから読み直す
            $fresh = Reservation::query()->lockForUpdate()->find($reservation->getKey());

            if ($fresh === null || ! in_array($fresh->status, $from, true)) {
                throw new TicketException($error);
            }

            $fresh->applyStatus($to);
            $fresh->{$timestamp} = now();
            $fresh->save();

            return $fresh;
        });
    }

    /**
     * UNIQUE制約違反（同時実行ですり抜けた二重登録）を、利用者向けのエラーに変換する。
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function guardUnique(string $message, Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (UniqueConstraintViolationException) {
            throw new TicketException($message);
        }
    }
}
