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
 * 同時実行（2人が同時にボタンを押す）への備えは二段構え:
 *   1. トランザクション＋行ロック（lockForUpdate）で、確認と更新の間に割り込ませない
 *   2. それでもすり抜けた場合は、DBのUNIQUE制約がエラーにして止める
 */
class ReservationService
{
    public function __construct(private readonly ReceptionHours $reception) {}

    /**
     * 呼び出しから30分を過ぎた予約を、不在（absence）にする。
     *
     * cronは使わない。画面の表示や操作の前にこのメソッドを呼ぶことで、
     * 「DBに記録した called_at」と「今の時刻」を比べて、その場で更新する。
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
                'calling_game' => null,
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
     * 本人による取り消し。順番待ち（reserved）のあいだだけできる。
     * 呼び出したあとは、店舗が台を空けて待っているので、本人からは取り消せない
     * （来店がなければ、30分後に自動で不在になる。店舗が「不在にする」を押してもよい）。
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

            if ($reservation->status === ReservationStatus::Calling) {
                throw new TicketException('お呼び出し中は取り消せません。');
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
     */
    public function callNext(GameType $game): Reservation
    {
        $busy = "{$game->label()}は、すでに呼び出し中のお客様がいます。";

        return $this->guardUnique($busy, fn () => DB::transaction(function () use ($game, $busy) {
            $this->expireOverdueCalls();

            if (Reservation::query()->where('calling_game', $game)->exists()) {
                throw new TicketException($busy);
            }

            $playing = Reservation::query()
                ->where('game_type', $game)
                ->where('status', ReservationStatus::Entering)
                ->count();

            if ($playing >= $game->tables()) {
                throw new TicketException("{$game->label()}は満台です。退店処理をしてから呼び出してください。");
            }

            $next = Reservation::query()
                ->where('game_type', $game)
                ->where('status', ReservationStatus::Reserved)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($next === null) {
                throw new TicketException("{$game->label()}の順番待ちのお客様はいません。");
            }

            $next->applyStatus(ReservationStatus::Calling);
            $next->called_at = now();
            $next->save();

            return $next;
        }));
    }

    /**
     * 入店照合。会員証QRの中身（ランダムな文字列）か、整理番号（数字）を受け取る。
     * calling の本人だけが通る。それ以外はエラーにして、DBは変更しない。
     */
    public function checkIn(string $code): Reservation
    {
        $code = trim($code);

        return DB::transaction(function () use ($code) {
            $this->expireOverdueCalls();

            $reservation = $this->findForCheckIn($code);

            if ($reservation === null || $reservation->status !== ReservationStatus::Calling) {
                throw new TicketException('呼び出し中ではありません。');
            }

            $reservation->applyStatus(ReservationStatus::Entering);
            $reservation->checked_in_at = now();
            $reservation->save();

            return $reservation;
        });
    }

    /**
     * 退店処理（プレイ終了）。
     */
    public function checkOut(Reservation $reservation): Reservation
    {
        return $this->transition(
            $reservation,
            from: ReservationStatus::Entering,
            to: ReservationStatus::Leaving,
            timestamp: 'checked_out_at',
            error: 'プレイ中のお客様ではありません。',
        );
    }

    /**
     * 店舗が手動で不在にする（30分を待たずに次へ進めたいとき）。
     */
    public function markAbsent(Reservation $reservation): Reservation
    {
        return $this->transition(
            $reservation,
            from: ReservationStatus::Calling,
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
     * @return Collection<int, array{game: GameType, tables: int, calling: ?Reservation, playing: Collection<int, Reservation>, waiting: Collection<int, Reservation>, free: int, canCall: bool, blockedReason: ?string}>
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
            $calling = $rows->firstWhere('status', ReservationStatus::Calling);
            $playing = $rows->where('status', ReservationStatus::Entering)->values();
            $waiting = $rows->where('status', ReservationStatus::Reserved)->values();

            $tables = $game->tables();

            // 「次を呼び出す」が押せない理由。押せるときは null。
            // 理由を画面に出して、スタッフが「なぜ押せないのか」で迷わないようにする。
            $blockedReason = match (true) {
                $calling !== null => '呼び出したお客様の到着を待っています。',
                $playing->count() >= $tables => '満台です。「退店」を押すと、次のお客様を呼び出せます。',
                $waiting->isEmpty() => '順番待ちのお客様がいません。',
                default => null,
            };

            return [
                'game' => $game,
                'tables' => $tables,
                'calling' => $calling,
                'playing' => $playing,
                'waiting' => $waiting,
                // 空いている台数（呼び出し中のお客様のぶんも、使う予定の台として数える）
                'free' => max(0, $tables - $playing->count() - ($calling ? 1 : 0)),
                'canCall' => $blockedReason === null,
                'blockedReason' => $blockedReason,
            ];
        });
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
            return Reservation::query()->with('user:id,nickname')->lockForUpdate()->find((int) $code);
        }

        $user = User::query()->where('qr_token', $code)->first();
        if ($user === null) {
            return null;
        }

        return Reservation::query()
            ->with('user:id,nickname')
            ->where('active_user_id', $user->getKey())
            ->lockForUpdate()
            ->first();
    }

    /**
     * 「from の状態なら to に進める」という単純な遷移。
     */
    private function transition(
        Reservation $reservation,
        ReservationStatus $from,
        ReservationStatus $to,
        string $timestamp,
        string $error,
    ): Reservation {
        return DB::transaction(function () use ($reservation, $from, $to, $timestamp, $error) {
            $this->expireOverdueCalls();

            // 画面に出ていた情報は古いかもしれないので、ロックを取ってDBから読み直す
            $fresh = Reservation::query()->lockForUpdate()->find($reservation->getKey());

            if ($fresh === null || $fresh->status !== $from) {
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
