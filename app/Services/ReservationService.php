<?php

namespace App\Services;

use App\Enums\GameType;
use App\Enums\ReservationStatus;
use App\Exceptions\TicketException;
use App\Models\Reservation;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 整理券のルールをまとめたクラス。
 * ステータスを変える処理は、コントローラに直接書かず、必ずここを通す。
 *
 * 同時実行（2人が同時にボタンを押す）への備え:
 *   - 1アカウント・1枠につき1予約 … トランザクション＋行ロック（アカウントの行をロックして、同じ人の操作を1つずつ処理する）。
 *     枠は「ダーツ」と「ミニゲーム（ビリヤード・テーブルサッカー・エアホッケーのどれか）」（GameType::group()）。
 *     ダーツとミニゲームの整理券は、1枚ずつ同時に持てる。同じゲームの2枚目は、DBのUNIQUE制約（active_user_id, game_type）も止める
 *   - 台数を超えて入店させない … そのゲームの「終わっていない予約」をまとめてロックしてから数える（lockLane）
 */
class ReservationService
{
    /** 行ロックどうしがぶつかった（デッドロック）ときに、やり直す回数 */
    private const ATTEMPTS = 3;

    /** 同行者が整理券を受け取ろうとしたときのメッセージ */
    public const COMPANION_CANNOT_TAKE = '同じ組の代表の方が整理券をお持ちのため、整理券を受け取れません。';

    public function __construct(private readonly ReceptionHours $reception) {}

    /**
     * 呼び出しから30分を過ぎても来店がない予約を、不在（absence）にする。
     *
     * cronは使わない。画面の表示や操作の前にこのメソッドを呼ぶことで、
     * 「DBに記録した called_at」と「今の時刻」を比べて、その場で更新する。
     *
     * 各メソッドは、トランザクションを始める「前」にこれを呼ぶ。
     * トランザクションの中で呼ぶと、そのあとルール違反のエラー（例: 取り消された整理券です）になったとき、
     * この更新まで一緒に取り消されて（ロールバック）、不在にならないまま残ってしまうため。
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

        // 画面の選択肢から消しても、古い画面から送られてくることがあるので、ここでも止める
        if (! $game->isEnabled()) {
            throw new TicketException("{$game->label()}の整理券は受け付けていません。");
        }

        $max = $game->maxPartySize();
        if ($partySize < 1 || $partySize > $max) {
            throw new TicketException("{$game->label()}の人数は1〜{$max}人で指定してください。");
        }

        // ミニゲームは、種類が違っても1枚まで（例：ビリヤードを持っていると、エアホッケーは受け取れない）
        $alreadyHas = "すでに{$game->groupLabel()}の整理券をお持ちです。";

        $this->expireOverdueCalls();

        return $this->guardUnique($alreadyHas, fn () => DB::transaction(function () use ($user, $game, $partySize, $alreadyHas) {
            // 同じアカウントからの同時リクエストを、ここで1つずつに並ばせる
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if ($user->activeReservations()->whereIn('game_type', $game->sameGroup())->exists()) {
                throw new TicketException($alreadyHas);
            }

            // 同じ枠の組に同行者として参加している人は、代表者の整理券で入店する（ほかの枠なら受け取れる）
            if ($user->activeGroups()->whereIn('reservations.game_type', $game->sameGroup())->exists()) {
                throw new TicketException(self::COMPANION_CANNOT_TAKE);
            }

            $reservation = new Reservation(['game_type' => $game, 'party_size' => $partySize]);
            $reservation->user()->associate($user);
            $reservation->applyStatus(ReservationStatus::Reserved);
            $reservation->save();

            return $reservation;
        }));
    }

    /**
     * 本人による取り消し。順番待ち・呼び出し中のあいだだけできる。
     *
     * 店に到着したあと（到着済み・プレイ中）は、本人からは取り消せない。
     * 到着済みの人には、店舗が台を取っておいて、次の呼び出しも止めて待っている。
     * 帰りたいときは、スタッフに声をかけてもらい、店舗画面の「不在」で取り消す。
     */
    public function cancel(User $user, GameType $game): Reservation
    {
        $this->expireOverdueCalls();

        return DB::transaction(function () use ($user, $game) {
            $reservation = Reservation::query()
                ->where('active_user_id', $user->getKey())
                ->where('game_type', $game)
                ->lockForUpdate()
                ->first();

            if ($reservation === null) {
                throw new TicketException('取り消せる整理券がありません。');
            }

            if ($reservation->status === ReservationStatus::Arrived) {
                throw new TicketException('到着の確認後は取り消せません。スタッフにお声がけください。');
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
        $this->expireOverdueCalls();

        return DB::transaction(function () use ($game) {
            $lane = $this->lockLane($game);

            $waiting = $this->inCallOrder($lane->where('status', ReservationStatus::Reserved));
            $playingElsewhere = $this->heldPlayingElsewhere($waiting, $game);
            $callable = $waiting->reject(fn (Reservation $r) => isset($playingElsewhere[$r->getKey()]))->values();

            $reason = $this->callBlockedReason(
                tables: $game->tables(),
                playing: $lane->where('status', ReservationStatus::Entering)->count(),
                arrived: $lane->where('status', ReservationStatus::Arrived)->count(),
                waiting: $callable->count(),
                heldPlayingElsewhere: count($playingElsewhere),
            );

            if ($reason !== null) {
                throw new TicketException("{$game->label()}：{$reason}");
            }

            // 保留した整理券（保留した順）→ ふつうの順番待ち（整理番号の小さい順）の先頭
            /** @var Reservation $next */
            $next = $callable->first();
            $next->applyStatus(ReservationStatus::Calling);
            $next->called_at = now();
            $next->held_at = null;
            $next->save();

            return $next;
        }, self::ATTEMPTS);
    }

    /**
     * 入店照合。会員証QRの中身（ランダムな文字列）か、整理番号（数字）を受け取る。
     * 呼び出されている組の人だけが通る（代表者でも、同行者として参加した人の会員証QRでもよい）。
     * それ以外は、理由をつけたエラーにして、DBは変更しない。
     *
     * 結果は2通り（戻り値の status で見分ける）:
     *   - entering … 台が空いていたので、入店した
     *   - arrived  … 満台だった。到着を記録して、30分の期限を止めた。台が空いたら優先して入店できる
     */
    public function checkIn(string $code): Reservation
    {
        $code = trim($code);

        $this->expireOverdueCalls();

        return DB::transaction(function () use ($code) {
            // まず、どの整理券かを調べる（ここではロックしない。見つからなければ、理由つきのエラーになる）
            $found = $this->findForCheckIn($code);

            // そのゲームの予約をまとめてロックしてから、最新の状態で判定する。
            // ロックした中にいない＝もう終わった整理券なので、その状態を読み直す。
            $lane = $this->lockLane($found->game_type);
            $reservation = $lane->firstWhere('id', $found->getKey()) ?? $found->fresh();

            if ($reason = $this->checkInBlockedReason($reservation->status)) {
                throw new TicketException($reason);
            }

            $this->ensureNotPlayingElsewhere($reservation);
            $this->ensureAllRegistered($reservation);

            return $this->admit($reservation, $lane);
        }, self::ATTEMPTS);
    }

    /**
     * 到着済み（台待ち）のお客様を、入店させる。店舗画面の「入店させる」ボタン用。
     * 台が空いていないとき、先に到着したお客様がまだ待っているときは、エラーにする。
     */
    public function enter(Reservation $reservation): Reservation
    {
        $this->expireOverdueCalls();

        return DB::transaction(function () use ($reservation) {
            $lane = $this->lockLane($reservation->game_type);
            $fresh = $lane->firstWhere('id', $reservation->getKey());

            if ($fresh === null || $fresh->status !== ReservationStatus::Arrived) {
                throw new TicketException('到着済みのお客様ではありません。');
            }

            $this->ensureNotPlayingElsewhere($fresh);
            $this->ensureAllRegistered($fresh);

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
     * 照合の画面で読み取った会員証QR（または手入力の整理番号）の人が、いまプレイ中（入店済み・未退店）の整理券。
     * 照合できなかったとき、その場で「退店にする」を出すために使う。プレイ中でなければ null。
     * 同行者のQRでも、組の整理券を返す。同時にプレイできるのは1つのゲームだけなので、多くても1枚。
     */
    public function playingFor(string $code): ?Reservation
    {
        $code = trim($code);

        if (preg_match('/\A[0-9]{1,9}\z/', $code) === 1) {
            $reservation = Reservation::query()->find((int) $code);

            return $reservation?->status === ReservationStatus::Entering ? $reservation : null;
        }

        $user = $code === '' ? null : User::query()->where('qr_token', $code)->first();

        return $user?->currentTickets()
            ->first(fn (Reservation $r) => $r->status === ReservationStatus::Entering);
    }

    /**
     * プレイ中の組の台を付け替える。店舗画面の「台を変える」用。
     * ほかの組がプレイ中の台を選んだときは、2組の台を入れ替える（その組は、こちらの組が使っていた台になる）。
     *
     * @return array{0: Reservation, 1: ?Reservation} 付け替えた組と、入れ替えになった組（いなければ null）
     */
    public function moveTable(Reservation $reservation, int $tableNo): array
    {
        return DB::transaction(function () use ($reservation, $tableNo) {
            // 2台の端末で同時に付け替えても、同じ台に2組が入らないように、そのゲームの整理券をまとめてロックする
            $lane = $this->lockLane($reservation->game_type);
            $fresh = $lane->firstWhere('id', $reservation->getKey());

            if ($fresh === null || $fresh->status !== ReservationStatus::Entering) {
                throw new TicketException('プレイ中のお客様ではありません。');
            }

            $tables = $fresh->game_type->tables();
            if ($tableNo < 1 || $tableNo > $tables) {
                throw new TicketException("{$fresh->game_type->label()}の台は1〜{$tables}から選んでください。");
            }

            if ($fresh->table_no === $tableNo) {
                return [$fresh, null];
            }

            $other = $lane->first(fn (Reservation $r) => $r->status === ReservationStatus::Entering
                && $r->table_no === $tableNo && ! $r->is($fresh));

            if ($other !== null) {
                $other->table_no = $fresh->table_no;
                $other->save();
            }

            $fresh->table_no = $tableNo;
            $fresh->save();

            return [$fresh, $other];
        }, self::ATTEMPTS);
    }

    /**
     * 延長（1ゲームだけ延長する。追加料金あり）。店舗画面の「延長」ボタン用。
     * プレイ中の組だけ、1組1回まで。追加料金（組の人数 × 1人あたりの金額）を一緒に記録する。
     */
    public function extend(Reservation $reservation): Reservation
    {
        return DB::transaction(function () use ($reservation) {
            // 画面に出ていた情報は古いかもしれないので、ロックを取ってDBから読み直す（2台の端末で同時に押しても1回だけ）
            $fresh = Reservation::query()->lockForUpdate()->find($reservation->getKey());

            if ($fresh === null || $fresh->status !== ReservationStatus::Entering) {
                throw new TicketException('プレイ中のお客様ではありません。');
            }

            $fee = $fresh->extensionFeeQuote();
            if ($fee === null) {
                throw new TicketException("{$fresh->game_type->label()}は延長できません。");
            }

            if ($fresh->extended_at !== null) {
                throw new TicketException('延長は1回までです。');
            }

            $fresh->extended_at = now();
            $fresh->extension_fee = $fee;
            $fresh->save();

            return $fresh;
        });
    }

    /**
     * 呼び出しの保留。店舗画面の「保留」ボタン用。呼び出し中（まだ来ていない）の組だけ。
     *
     * 例：ミニゲームのプレイ中にダーツの順番が来たが、お客様がミニゲームを続けたいとき。
     * 保留した整理券は、呼び出し中から順番待ちに戻り、順番待ちの最優先になる（次に呼び出すとき、いちばん先に呼ばれる）。
     * 30分の期限も止まる（呼び出し中ではなくなるため）。台はほかのお客様を呼び出して使える。
     *
     * ほかのゲームをプレイ中のあいだは、保留した整理券を飛ばして、次の人を呼び出す（heldPlayingElsewhere）。
     * プレイが終わって「退店」になったら、最優先で呼び出せるようになる。
     */
    public function hold(Reservation $reservation): Reservation
    {
        $this->expireOverdueCalls();

        return DB::transaction(function () use ($reservation) {
            // 画面に出ていた情報は古いかもしれないので、ロックを取ってDBから読み直す（2台の端末で同時に押しても1回だけ）
            $fresh = Reservation::query()->lockForUpdate()->find($reservation->getKey());

            if ($fresh === null || $fresh->status !== ReservationStatus::Calling) {
                throw new TicketException('呼び出し中のお客様ではありません。');
            }

            $fresh->applyStatus(ReservationStatus::Reserved);
            $fresh->held_at = now();
            $fresh->save();

            return $fresh;
        });
    }

    /**
     * 店舗が手動で不在にする（30分を待たずに取り消したいとき。到着済みの人が帰ってしまったときも使う）。
     * 保留中の整理券も、不在にできる（保留したまま帰ってしまったとき）。
     */
    public function markAbsent(Reservation $reservation): Reservation
    {
        $this->expireOverdueCalls();

        return DB::transaction(function () use ($reservation) {
            $fresh = Reservation::query()->lockForUpdate()->find($reservation->getKey());

            $absentable = $fresh !== null
                && (in_array($fresh->status, [ReservationStatus::Calling, ReservationStatus::Arrived], true) || $fresh->isHeld());

            if (! $absentable) {
                throw new TicketException('呼び出し中のお客様ではありません。');
            }

            $fresh->applyStatus(ReservationStatus::Absence);
            $fresh->cancelled_at = now();
            $fresh->save();

            return $fresh;
        });
    }

    // ---- 同行者 ----

    /**
     * 同行者として参加できない理由。参加できるときは null。
     * 参加の確認画面（理由を見せる）と、実際の参加（join）の両方が、同じ判定を使う。
     */
    public function joinBlockedReason(User $user, Reservation $reservation): ?string
    {
        if (! $reservation->status->isActive()) {
            return 'この整理券は、すでに終了しています。';
        }

        if ($reservation->user_id === $user->getKey()) {
            return 'ご自身が受け取った整理券です。同じ組の方に、このQRコードを読み取ってもらってください。';
        }

        if ($reservation->companions()->whereKey($user->getKey())->exists()) {
            return 'すでにこの組の同行者として参加しています。';
        }

        // 入店したあと（プレイ中）は、人を足せない。同行者の登録は、入店する前に済ませてもらう
        if ($reservation->status === ReservationStatus::Entering) {
            return 'この組はすでに入店しているため、同行者を追加できません。同行者の登録は、入店する前に済ませてください。';
        }

        // 途中退店があった組には、あとから人を足せない（抜けた人の代わりに、別の人を入れて遊べないように）
        if ($reservation->member_checked_out_at !== null) {
            return 'この組は途中退店があったため、同行者を追加できません。';
        }

        // 同じ枠（ダーツ／ミニゲーム）の整理券は、代表者・同行者あわせて1人1つまで（ほかの枠の整理券を持っていても参加できる）
        $game = $reservation->game_type;

        if ($user->activeReservations()->whereIn('game_type', $game->sameGroup())->exists()) {
            return "ご自身の{$game->groupLabel()}の整理券をお持ちのため、同行者として参加できません。参加するには、先にご自身の整理券を取り消してください。";
        }

        if ($user->activeGroups()->whereIn('reservations.game_type', $game->sameGroup())->exists()) {
            return "{$game->groupLabel()}のほかの組に、同行者として参加しています。";
        }

        if ($reservation->companions()->count() >= $reservation->companionLimit()) {
            return "この組の人数（{$reservation->party_size}名）分の同行者が、すでに登録されています。";
        }

        return null;
    }

    /**
     * 同行者として参加する（同行者用QRコードを読んだ人が、確認画面で「参加する」を押したとき）。
     */
    public function join(User $user, Reservation $reservation): Reservation
    {
        $this->expireOverdueCalls();

        return DB::transaction(function () use ($user, $reservation) {
            // 同じ人が「整理券を受け取る」と「参加する」を同時に押しても、1つずつ順番に処理させる（create と同じロック）
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            // 同じ整理券に、何人も同時に参加しようとしても、人数の上限を超えないようにする
            $fresh = Reservation::query()->lockForUpdate()->findOrFail($reservation->getKey());

            if ($reason = $this->joinBlockedReason($user, $fresh)) {
                throw new TicketException($reason);
            }

            $fresh->companions()->attach($user);

            return $fresh;
        });
    }

    /**
     * 同行者が、自分で組から抜ける（まちがえて参加したとき）。
     * プレイ中は抜けられない（もう入店しているため）。
     */
    public function leave(User $user, GameType $game): Reservation
    {
        $this->expireOverdueCalls();

        return DB::transaction(function () use ($user, $game) {
            $group = $user->activeGroups()->where('reservations.game_type', $game)->lockForUpdate()->first();

            if ($group === null) {
                throw new TicketException('同行者として参加している組はありません。');
            }

            // 抜けられるのは、呼び出し中・到着済み・入店から5分以内だけ（代表者が外すときと同じ）
            if ($reason = $group->companionRemovalBlockedReason('組から抜けられません')) {
                throw new TicketException($reason);
            }

            $group->companions()->detach($user);

            return $group;
        });
    }

    /**
     * 代表者が、同行者を組から外す（知らない人が参加してしまったときなど）。
     * 外したら、同行者用QRコードは作り直す（古いQRコードは使えなくなる）。
     */
    public function removeCompanion(User $representative, User $companion): Reservation
    {
        $this->expireOverdueCalls();

        return DB::transaction(function () use ($representative, $companion) {
            // 代表者の整理券（ゲームごとに1枚まで）のうち、その人が同行者として入っている組
            $reservation = Reservation::query()
                ->where('active_user_id', $representative->getKey())
                ->whereHas('companions', fn ($q) => $q->whereKey($companion->getKey()))
                ->lockForUpdate()
                ->first();

            // 外せるのは、呼び出し中・到着済み・入店から5分以内だけ（Reservation::companionRemovalBlockedReason）。
            // それより後に途中で帰る人がいるときは、スタッフが店舗画面の「退店」で外す（checkOutMember）。
            if ($reservation !== null && ($reason = $reservation->companionRemovalBlockedReason())) {
                throw new TicketException($reservation->status === ReservationStatus::Entering
                    ? "{$reason}途中で帰る方がいるときは、スタッフにお声がけください。"
                    : $reason);
            }

            return $this->detachCompanion($reservation, $companion);
        });
    }

    /**
     * スタッフが、組の1人だけを退店にする（来ていない人・先に帰った人がいるとき）。
     * 終わっていない整理券なら、どの状態でも使える（プレイ中も）。組の整理券そのものは続く。
     *
     *   - 同行者のとき … 組から外す
     *   - 代表者のとき … いちばん先に参加した同行者が、新しい代表者になる（整理券を引き継ぐ）。
     *                     同行者がいないとき（1人だけの組）は、組の「退店」「不在」を使ってもらう
     *
     * 退店にした人は、この組と関係がなくなる（スコア入力の候補から消え、自分で整理券を受け取れるようになる）。
     * 戻り値の整理券の user が、操作のあとの代表者。
     */
    public function checkOutMember(Reservation $reservation, User $member): Reservation
    {
        $this->expireOverdueCalls();

        return DB::transaction(function () use ($reservation, $member) {
            // 画面に出ていた情報は古いかもしれないので、ロックを取ってDBから読み直す
            $fresh = Reservation::query()
                ->whereNotNull('active_user_id')
                ->lockForUpdate()
                ->find($reservation->getKey());

            if ($fresh === null) {
                throw new TicketException('終わった整理券です。');
            }

            if ($fresh->user_id !== $member->getKey()) {
                $this->detachCompanion($fresh, $member);
                $this->markMemberCheckedOut($fresh);

                return $fresh->load('user');
            }

            // 代表者のとき。いちばん先に参加した同行者に引き継ぐ
            $successor = $fresh->companions()->first();
            if ($successor === null) {
                throw new TicketException('同行者がいない組です。組全体の「退店」か「不在」を使ってください。');
            }

            // 先に同行者の一覧から外してから、代表者にする（同じ人が代表者と同行者を兼ねないように）
            $fresh->companions()->detach($successor);
            $fresh->user()->associate($successor);
            $fresh->applyStatus($fresh->status); // active_user_id（1ゲーム1人1枚のための列）も新しい代表者にする
            // 同行者用QRコードは、新しい代表者のマイページに出る。古いQRコードは使えなくする
            $fresh->invite_token = Str::random(40);
            $this->markMemberCheckedOut($fresh);

            return $fresh;
        });
    }

    /**
     * 組の人数を1人減らす。店舗画面の「人数を1人減らす」ボタン用。
     * 例：2名で整理券を受け取ったが、実際には1人で来たとき（来なかった人が同行者登録していないとき）。
     *
     *   - 使えるのは、呼び出し中・到着済み（台待ち）と、入店から5分以内だけ（Reservation::reducePartyBlockedReason）。
     *     スキャンでそのまま入店になったあとも、集金前に直せるように5分だけ残す。押しまちがいを防ぐため、それより後は使えない
     *   - 減らせるのは、同行者登録していない分だけ（下限は 代表者1人＋登録済みの同行者数）。
     *     登録済みの人が来ていないときは、その人の「退店」を使う
     *   - 入店済みなら、記録した入店料金も新しい人数で計算し直す（集金する前の訂正として使う）
     *   - 延長したあとは減らせない（延長料金はもう受け取っているため）
     */
    public function reduceParty(Reservation $reservation): Reservation
    {
        return DB::transaction(function () use ($reservation) {
            // 画面に出ていた情報は古いかもしれないので、ロックを取ってDBから読み直す（2台の端末で同時に押しても、1人ずつ減る）
            $fresh = Reservation::query()
                ->whereNotNull('active_user_id')
                ->lockForUpdate()
                ->find($reservation->getKey());

            if ($fresh === null) {
                throw new TicketException('終わった整理券です。');
            }

            // 呼び出し中・到着済み・入店から5分以内（延長前）だけ。画面のボタンが古くても、ここで必ず確かめる
            if ($reason = $fresh->reducePartyBlockedReason()) {
                throw new TicketException($reason);
            }

            $registered = $fresh->companions()->count();

            if ($fresh->party_size - 1 < 1 + $registered) {
                throw new TicketException($registered > 0
                    ? 'これ以上は減らせません。登録済みの方が来ていないときは、その方の「退店」を押してください。'
                    : 'これ以上は減らせません（1名の組です）。');
            }

            $fresh->party_size -= 1;

            // 入店済み（料金を記録済み）なら、新しい人数で計算し直す
            if ($fresh->entry_fee !== null) {
                $fresh->entry_fee = $fresh->entryFeeQuote();
            }

            $fresh->save();

            return $fresh;
        });
    }

    /**
     * 途中退店があったことを記録する（最初の1回の日時を残す）。
     * これ以降、この整理券には同行者を追加できない（joinBlockedReason を参照）。
     *
     * 組の人数（party_size）も1人減らす。party_size は「今この組にいる人数」として扱うため、
     * これから受け取る料金（延長料金・入店前なら入店料金）が、残っている人数分になる。
     * すでに受け取った料金（entry_fee・extension_fee）は、記録した金額のまま変えない（返金はしない）。
     */
    private function markMemberCheckedOut(Reservation $reservation): void
    {
        $reservation->member_checked_out_at ??= now();
        // 代表者は必ず残るので1人未満にはならないが、念のため1で止める
        $reservation->party_size = max(1, $reservation->party_size - 1);
        $reservation->save();
    }

    /**
     * 同行者を外す処理の本体（代表者が外すときと、スタッフが外すときで共通）。
     * 呼び出し元で、整理券をロックしてから呼ぶ。
     */
    private function detachCompanion(?Reservation $reservation, User $companion): Reservation
    {
        if ($reservation === null || ! $reservation->companions()->whereKey($companion->getKey())->exists()) {
            throw new TicketException('この組の同行者ではありません。');
        }

        $reservation->companions()->detach($companion);

        // 同行者用QRコードの中身を作り直す。
        // 外された人が古いQRコード（URL）を持っていても、もう参加し直せないようにするため。
        // すでに参加している同行者は、そのまま残る。代表者のマイページには、新しいQRコードが出る
        // （あとから来た人は、その新しいQRコードで参加し直せる）。
        $reservation->invite_token = Str::random(40);
        $reservation->save();

        return $reservation;
    }

    /**
     * いまの順番待ち（ゲームごと）。整理券を受け取る前の人に「いま○組（○人）待ち」と見せるために使う。
     *
     * 数えるのは順番待ち（Reserved。保留中も含む）だけ。いま整理券を受け取ると、この組数だけ前に並ぶことになる
     * （waitingAhead で、自分より大きい番号を数えないのと同じ）。呼び出し中・プレイ中の組は数えない。
     * 出すのは組数と人数の合計だけで、名前や番号は出さない。
     *
     * @param  list<GameType>  $games
     * @return array<string, array{groups: int, people: int}> キーは GameType の値
     */
    public function waitingCounts(array $games): array
    {
        $rows = Reservation::query()
            ->where('status', ReservationStatus::Reserved)
            ->whereIn('game_type', array_map(fn (GameType $game) => $game->value, $games))
            ->groupBy('game_type')
            ->selectRaw('game_type, count(*) as groups_count, coalesce(sum(party_size), 0) as people_count')
            ->toBase()
            ->get()
            ->keyBy('game_type');

        $counts = [];
        foreach ($games as $game) {
            $row = $rows->get($game->value);
            $counts[$game->value] = [
                'groups' => (int) ($row->groups_count ?? 0),
                'people' => (int) ($row->people_count ?? 0),
            ];
        }

        return $counts;
    }

    /**
     * 自分より前に待っている組数（同じゲームの中で）。
     * 保留した整理券は、ふつうの順番待ちより前（保留した順）に並ぶ（inCallOrder と同じ並び）。
     */
    public function waitingAhead(Reservation $reservation): int
    {
        $waiting = Reservation::query()
            ->where('game_type', $reservation->game_type)
            ->where('status', ReservationStatus::Reserved);

        if ($reservation->held_at !== null) {
            return $waiting
                ->whereNotNull('held_at')
                ->where(fn ($q) => $q
                    ->where('held_at', '<', $reservation->held_at)
                    ->orWhere(fn ($q) => $q->where('held_at', $reservation->held_at)->where('id', '<', $reservation->getKey())))
                ->count();
        }

        return $waiting
            ->where(fn ($q) => $q->whereNotNull('held_at')->orWhere('id', '<', $reservation->getKey()))
            ->count();
    }

    /**
     * 店舗画面に出す、ゲームごとの状況。
     *
     * others は「この組の誰かが、ほかのゲームの整理券も持っている」ときの一覧（整理番号 => 説明の文字列のリスト）。
     * 例：ミニゲームをプレイ中の人の、ダーツの順番が来たとき。スタッフが店舗画面で気づけるようにする。
     *
     * @return Collection<int, array{game: GameType, tables: int, calling: Collection<int, Reservation>, arrived: Collection<int, Reservation>, playing: Collection<int, Reservation>, tableMap: array<int, ?Reservation>, unassigned: Collection<int, Reservation>, waiting: Collection<int, Reservation>, nextId: ?int, playingElsewhere: array<int, string>, free: int, canCall: bool, blockedReason: ?string, others: array<int, list<string>>}>
     */
    public function board(): Collection
    {
        $this->expireOverdueCalls();

        $all = Reservation::query()
            ->with(['user:id,nickname', 'companions:id,nickname'])
            ->whereNotNull('active_user_id')
            ->orderBy('id')
            ->get();
        $active = $all->groupBy(fn (Reservation $r) => $r->game_type->value);
        $others = $this->otherTickets($all);
        $holdingOthers = $this->otherTickets($all, onlyHeld: true);

        // 出店中のゲームと、出店をやめたが受付中の整理券が残っているゲーム（片付けられるように出す）
        $games = collect(GameType::cases())
            ->filter(fn (GameType $game) => $game->isEnabled() || $active->has($game->value))
            ->values();

        return $games->map(function (GameType $game) use ($active, $others, $holdingOthers) {
            $rows = $active->get($game->value, collect());
            $calling = $rows->where('status', ReservationStatus::Calling)->values();
            $arrived = $this->inArrivalOrder($rows->where('status', ReservationStatus::Arrived));
            // 台の番号の順（台が未設定の組は最後）
            $playing = $rows->where('status', ReservationStatus::Entering)
                ->sortBy(fn (Reservation $r) => [$r->table_no ?? PHP_INT_MAX, $r->getKey()])
                ->values();
            // 呼び出す順（保留した整理券が先）
            $waiting = $this->inCallOrder($rows->where('status', ReservationStatus::Reserved));
            $playingElsewhere = $this->heldPlayingElsewhere($waiting, $game);
            $next = $waiting->first(fn (Reservation $r) => ! isset($playingElsewhere[$r->getKey()]));

            $tables = $game->tables();

            // 台ごとに、どの組がプレイ中か（台の番号 => 整理券。空いている台は null）
            $tableMap = [];
            for ($no = 1; $no <= $tables; $no++) {
                $tableMap[$no] = $playing->firstWhere('table_no', $no);
            }

            // 「次を呼び出す」が押せない理由。押せるときは null。
            // 理由を画面に出して、スタッフが「なぜ押せないのか」で迷わないようにする。
            $blockedReason = $this->callBlockedReason(
                $tables,
                $playing->count(),
                $arrived->count(),
                $waiting->count() - count($playingElsewhere),
                count($playingElsewhere),
            );

            return [
                'game' => $game,
                'tables' => $tables,
                // まだ来ていないお客様（何組いてもよい）
                'calling' => $calling,
                // 来店したが満台だったお客様。到着が早い順。上から「空き」の数だけ入店させられる
                'arrived' => $arrived,
                // プレイ中の組（台の番号の順）
                'playing' => $playing,
                'tableMap' => $tableMap,
                // プレイ中なのに台が決まっていない組（この機能を入れる前に入店した組や、台数の設定を減らしたとき）
                'unassigned' => $playing->filter(fn (Reservation $r) => $r->table_no === null || $r->table_no > $tables)->values(),
                // 呼び出す順。保留した整理券が先頭に来る
                'waiting' => $waiting,
                // 次に「次のお客様を呼び出す」で呼ばれる整理番号（いなければ null）
                'nextId' => $next?->getKey(),
                // 保留中で、ほかのゲームをプレイ中の整理券（整理番号 => ゲーム名）。プレイが終わるまで呼び出さない
                'playingElsewhere' => $playingElsewhere,
                // 呼び出し中・到着済みで、組の誰かがほかのゲームをプレイ中の整理券（整理番号 => ゲーム名）。
                // そのゲームを退店するまで入店できないので、店舗画面で知らせる（保留を勧める）
                'blockedByPlay' => $this->playingElsewhere($calling->concat($arrived), $game),
                // 空いている台数
                'free' => max(0, $tables - $playing->count()),
                'canCall' => $blockedReason === null,
                'blockedReason' => $blockedReason,
                'others' => $others,
                // 組の誰かが、ほかのゲームの整理券を保留している組（整理番号 => 説明の文字列のリスト）。
                // プレイ中の組に「退店」の押し忘れの注意を出すために使う（押し忘れると、保留した整理券が呼ばれないため）
                'holdingOthers' => $holdingOthers,
            ];
        });
    }

    /**
     * 組のメンバー（代表者・同行者）が持っている、ほかのゲームの整理券の説明。
     * 例：[12 => ['ミニゲーム 15番（プレイ中）']]。ほかのゲームの整理券がない組は入らない。
     * onlyHeld が true なら、保留中の整理券だけ（例：[15 => ['ダーツ 12番（保留中）']]）。
     *
     * @param  Collection<int, Reservation>  $active  終わっていない整理券（user と companions を読み込み済み）
     * @return array<int, list<string>>
     */
    private function otherTickets(Collection $active, bool $onlyHeld = false): array
    {
        // 人（ユーザーID）→ その人が関わっている整理券
        $byMember = [];
        foreach ($active as $reservation) {
            foreach ($this->memberIds($reservation) as $id) {
                $byMember[$id][] = $reservation;
            }
        }

        $result = [];
        foreach ($active as $reservation) {
            $lines = collect($this->memberIds($reservation))
                ->flatMap(fn (int $id) => $byMember[$id] ?? [])
                ->reject(fn (Reservation $other) => $other->game_type === $reservation->game_type)
                ->filter(fn (Reservation $other) => ! $onlyHeld || $other->isHeld())
                ->unique(fn (Reservation $other) => $other->getKey())
                ->map(fn (Reservation $other) => "{$other->game_type->label()} {$other->id}番（".($other->isHeld() ? '保留中' : $other->status->label()).'）')
                ->values()
                ->all();

            if ($lines !== []) {
                $result[$reservation->getKey()] = $lines;
            }
        }

        return $result;
    }

    /**
     * 組のメンバー（代表者と同行者）のユーザーID。
     *
     * @return list<int>
     */
    private function memberIds(Reservation $reservation): array
    {
        return collect([$reservation->user_id])
            ->concat($reservation->companions->modelKeys())
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * 「次のお客様を呼び出す」ができない理由。できるときは null。
     * 実際の呼び出し（callNext）と、画面のボタン（board）の両方が、同じ判定を使う。
     *
     * 呼び出し中でまだ来ていないお客様（calling）が何組いても、呼び出しは止めない。
     */
    private function callBlockedReason(int $tables, int $playing, int $arrived, int $waiting, int $heldPlayingElsewhere = 0): ?string
    {
        return match (true) {
            $playing >= $tables => '満台です。「退店」を押すと、次のお客様を呼び出せます。',
            // 空いた台は、先に到着して待っているお客様のもの
            $playing + $arrived >= $tables => '到着済みのお客様を、先に入店させてください。',
            $waiting === 0 && $heldPlayingElsewhere > 0 => '保留中のお客様は、ほかのゲームをプレイ中です。そのゲームが「退店」になると呼び出せます。',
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
            // 料金のあるゲームは、入店したときの金額（人数 × 1人あたり）を記録する。
            // あとで料金の設定を変えても、過去の記録が変わらないように、金額そのものを残す
            $reservation->entry_fee = $reservation->entryFeeQuote();
            // 空いている台のうち、番号のいちばん小さい台に案内する（スタッフは店舗画面で付け替えられる）
            $reservation->table_no = $this->freeTable($lane, $reservation->game_type);
        } elseif ($reservation->status === ReservationStatus::Calling) {
            $reservation->applyStatus(ReservationStatus::Arrived);
            $reservation->arrived_at = now();
        }

        $reservation->save();

        return $reservation;
    }

    /**
     * 空いている台のうち、番号のいちばん小さい台。空いている台がなければ null。
     * $lane はそのゲームの終わっていない整理券（lockLane でロック済み）。プレイ中の整理券が使っている台を除く。
     */
    private function freeTable(Collection $lane, GameType $game): ?int
    {
        $used = $lane->where('status', ReservationStatus::Entering)->pluck('table_no')->filter()->all();

        for ($no = 1; $no <= $game->tables(); $no++) {
            if (! in_array($no, $used, true)) {
                return $no;
            }
        }

        return null;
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
     * 順番待ちを、呼び出す順に並べる。
     * 保留した整理券が先（保留した順）、そのあとふつうの順番待ち（整理番号の小さい順）。
     *
     * @param  Collection<int, Reservation>  $reservations
     * @return Collection<int, Reservation>
     */
    private function inCallOrder(Collection $reservations): Collection
    {
        return $reservations
            ->sortBy(fn (Reservation $r) => [$r->held_at === null ? 1 : 0, $r->held_at?->getTimestamp() ?? 0, $r->getKey()])
            ->values();
    }

    /**
     * 保留中の整理券のうち、組の誰かが、ほかのゲームをプレイ中（入店中）のもの。
     * そのゲームのプレイが終わるまでは呼び出さない（呼んでも来られず、台が空いたままになるため）。
     *
     * @param  Collection<int, Reservation>  $waiting  同じゲームの順番待ち
     * @return array<int, string> 整理番号 => プレイ中のゲーム名
     */
    private function heldPlayingElsewhere(Collection $waiting, GameType $game): array
    {
        return $this->playingElsewhere($waiting->filter(fn (Reservation $r) => $r->held_at !== null), $game);
    }

    /**
     * 入店させる前の確認。組の誰かが、ほかのゲームをプレイ中（入店して、まだ退店していない）なら入店させない。
     * 同じ人が2つのゲームに同時に入店しないようにする（ユーザー決定 12/15）。
     * 先にプレイ中のゲームの「退店」を押してもらう。
     */
    private function ensureNotPlayingElsewhere(Reservation $reservation): void
    {
        $game = $this->playingElsewhere(collect([$reservation]), $reservation->game_type)[$reservation->getKey()] ?? null;

        if ($game !== null) {
            throw new TicketException("{$game}をプレイ中のお客様です。{$game}の「退店」を押してから、入店させてください。");
        }
    }

    /**
     * 渡した整理券のうち、組の誰か（代表者・同行者）が、ほかのゲームをプレイ中のもの。
     *
     * @param  Collection<int, Reservation>  $reservations  game の整理券
     * @return array<int, string> 整理番号 => プレイ中のゲーム名
     */
    private function playingElsewhere(Collection $reservations, GameType $game): array
    {
        if ($reservations->isEmpty()) {
            return [];
        }

        // ほかのゲームをプレイ中の人（ユーザーID => ゲーム名）
        $playing = [];
        Reservation::query()
            ->with('companions:id')
            ->where('game_type', '!=', $game)
            ->where('status', ReservationStatus::Entering)
            ->get()
            ->each(function (Reservation $r) use (&$playing) {
                foreach ($this->memberIds($r) as $id) {
                    $playing[$id] = $r->game_type->label();
                }
            });

        $result = [];
        foreach ((new EloquentCollection($reservations->all()))->load('companions:id') as $reservation) {
            foreach ($this->memberIds($reservation) as $id) {
                if (isset($playing[$id])) {
                    $result[$reservation->getKey()] = $playing[$id];
                    break;
                }
            }
        }

        return $result;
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
     * 読み取った文字列から整理券を探す。数字だけなら整理番号、それ以外は会員証QRとして扱う。
     * 見つからないときは、スタッフに見せる理由をつけてエラーにする。
     *
     * 会員証QRのときは、その人の「終わっていない整理券」を返す。なければ、いちばん新しい整理券を返す
     * （「退店済みです」「取り消されています」のように、理由を伝えるため）。
     *
     * ダーツとミニゲームの整理券を両方持っている人は、入店できる整理券（呼び出し中・到着済み）を選ぶ。
     * 両方とも呼び出されているときは、先に呼び出されたほう。別のほうは、整理番号の手入力で照合する。
     */
    private function findForCheckIn(string $code): Reservation
    {
        // 整理番号（手入力）
        if (preg_match('/\A[0-9]{1,9}\z/', $code) === 1) {
            return Reservation::query()->find((int) $code)
                ?? throw new TicketException(((int) $code).'番の整理券はありません。');
        }

        // 会員証QR。登録されている文字列と一致しなければ、この店の会員証ではない
        // （ほかのサイトのQRコードを読んだ、読み取りに失敗して文字が欠けた、など）。
        $user = $code === '' ? null : User::query()->where('qr_token', $code)->first();
        if ($user === null) {
            throw new TicketException('無効なQRコードです。');
        }

        // 代表者として持っている整理券と、同行者として参加している組の整理券から探す。
        // 同行者のQRでも、組の整理券（代表者の整理券）で照合する。
        $active = $user->currentTickets();
        $admittable = $active
            ->filter(fn (Reservation $r) => $this->checkInBlockedReason($r->status) === null)
            ->sortBy(fn (Reservation $r) => [$r->called_at?->getTimestamp(), $r->getKey()]);
        if ($found = $admittable->first() ?? $active->first()) {
            return $found;
        }

        // どちらもないときは、終わった整理券のうち、いちばん新しいもの（「退店済み」などの理由を出すため）。
        // 自分の整理券と、同行者として参加した整理券の両方から選ぶ。
        $ownLast = $user->reservations()->latest('id')->first();
        $groupLast = $user->companionOf()->latest('reservations.id')->first();

        return collect([$ownLast, $groupLast])->filter()->sortByDesc('id')->first()
            ?? throw new TicketException('整理券をお持ちではありません。');
    }

    /**
     * その状態の整理券では入店できない理由。入店できる状態（呼び出し中・到着済み）なら null。
     */
    /**
     * 入店できるのは、組の全員（券の人数分）が登録済みのときだけ（代表者＋同行者 ＝ 人数）。
     * 来ていない人の分は、店舗画面の「人数を1人減らす」で人数を直してから入店する。
     * こうしておくと、券の人数＝実際に来た人数になり、料金・スコア記録がずれない。
     */
    private function ensureAllRegistered(Reservation $reservation): void
    {
        if (! config('ticket.require_companions')) {
            return;
        }

        $missing = $reservation->unregisteredCount();

        if ($missing > 0) {
            $registered = $reservation->party_size - $missing;

            throw new TicketException("同行者の登録が済んでいません（{$reservation->party_size}名のうち{$registered}名が登録済み）。"
                .'同じ組の方に、代表者のスマホの同行者用QRコードを読み取ってもらってください。'
                .'来ていない方の分は、店舗画面の「人数を1人減らす」を押してください。');
        }
    }

    private function checkInBlockedReason(ReservationStatus $status): ?string
    {
        return match ($status) {
            ReservationStatus::Calling, ReservationStatus::Arrived => null,
            ReservationStatus::Reserved => 'まだ呼び出されていません。',
            ReservationStatus::Entering => 'すでに入店しています。',
            ReservationStatus::Leaving => '退店済みの整理券です。',
            ReservationStatus::Cancel => '取り消された整理券です。',
            // 30分を過ぎたとき。店舗が「不在」を押したときも、ここに来る
            ReservationStatus::Absence => '呼び出しから時間が過ぎたため、取り消された整理券です。',
        };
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
        $this->expireOverdueCalls();

        return DB::transaction(function () use ($reservation, $from, $to, $timestamp, $error) {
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
