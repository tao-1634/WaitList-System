<?php

namespace Tests\Feature;

use App\Enums\DartsGame;
use App\Enums\GameType;
use App\Enums\ReservationStatus;
use App\Exceptions\TicketException;
use App\Models\DartScore;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 同行者（代表者の整理券に参加した人）のテスト。
 */
class CompanionTest extends TestCase
{
    use RefreshDatabase;

    private ReservationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ReservationService::class);
    }

    /** 代表者が整理券を受け取る */
    private function ticket(int $partySize = 3, GameType $game = GameType::Darts, string $nickname = 'だいひょう'): Reservation
    {
        return $this->service->create(User::factory()->create(['nickname' => $nickname]), $game, $partySize);
    }

    private function joinUrl(Reservation $reservation): string
    {
        return route('companions.show', $reservation->invite_token);
    }

    // ---- 同行者用QRコード ----

    public function test_整理券には推測できない同行者用の文字列が付く(): void
    {
        $a = $this->ticket();
        $b = $this->ticket(nickname: 'べつのひと');

        $this->assertSame(40, strlen($a->invite_token));
        $this->assertNotSame($a->invite_token, $b->invite_token);
        // JSONなどにしたときは、出さない
        $this->assertArrayNotHasKey('invite_token', $a->toArray());
    }

    public function test_代表者のマイページに同行者用_q_rが出て1人のときは出ない(): void
    {
        $reservation = $this->ticket(3);
        $this->actingAs($reservation->user);

        // 同行者用QRコードは、ボタン（<details> の <summary>）を押したときに開く中にある。会員証QRより下
        $this->get('/dashboard')->assertOk()
            ->assertSee('同行者の登録')
            ->assertSee('（0 / 2人）')
            ->assertSeeInOrder(['会員証QRコード', '<details', '同行者用QRコードを表示する', $this->joinUrl($reservation), '</details>'], false);

        $solo = $this->ticket(1, nickname: 'ひとり');
        $this->actingAs($solo->user);
        $this->get('/dashboard')->assertOk()->assertDontSee('同行者の登録');
    }

    // ---- 参加 ----

    public function test_同行者用_q_rを読んで参加すると整理券を受け取れなくなる(): void
    {
        $reservation = $this->ticket(3);
        $this->actingAs($companion = User::factory()->create(['nickname' => 'どうこう']));

        // 確認画面を開いただけでは、参加にならない
        $this->get($this->joinUrl($reservation))->assertOk()
            ->assertSee('だいひょう様')
            ->assertSee('同行者として参加する');
        $this->assertSame(0, $reservation->companions()->count());

        $this->post($this->joinUrl($reservation))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'だいひょう様の組に、同行者として参加しました。');
        $this->assertTrue($reservation->companions()->whereKey($companion->id)->exists());

        // 同行者のマイページには、組の整理券が出る。同じゲーム（ダーツ）の整理券は受け取れず、ほかのゲームだけ受け取れる
        $this->get('/dashboard')->assertOk()
            ->assertSee('同行者として参加中')
            ->assertSee('だいひょう様の組')
            ->assertSee('待ち組数')
            ->assertSee('ミニゲームの整理券を受け取る')
            ->assertDontSee('整理券を取り消す');

        // 整理券を受け取る画面には、ミニゲームだけが出る。ダーツを送っても断られる
        $this->get('/reservations/create')->assertOk()
            ->assertSee('value="billiards"', false)
            ->assertDontSee('value="darts"', false);
        $this->post('/reservations', ['game_type' => 'darts', 'party_size' => 1])->assertSessionHasErrors('ticket');
        $this->assertSame(1, Reservation::count());
    }

    public function test_同行者のスマホにも呼び出しが出る(): void
    {
        $reservation = $this->ticket(2);
        $companion = User::factory()->create();
        $this->service->join($companion, $reservation);
        $this->actingAs($companion);

        $this->get('/dashboard/status')->assertJsonPath('tickets.0.status', 'reserved')->assertJsonPath('tickets.0.waiting_ahead', 0);

        $this->service->callNext(GameType::Darts);

        $this->get('/dashboard/status')->assertJsonPath('tickets.0.status', 'calling')->assertJsonPath('tickets.0.waiting_ahead', null);
        $this->get('/dashboard')->assertOk()->assertSee('お呼び出し済みです')->assertSee('data-deadline', false);
        $this->get('/ranking')->assertOk()->assertSee('お呼び出し済みです');
    }

    public function test_グループの顔ぶれが変わるとマイページがそれに気づける(): void
    {
        $reservation = $this->ticket(3);
        $representative = $reservation->user;
        $statusOf = fn (User $user) => $this->actingAs($user)->getJson('/dashboard/status')->assertOk()->json('members');

        // 整理券に関わっていない人は空
        $this->assertSame('', $statusOf(User::factory()->create()));

        // 画面を表示したときの値と、数秒おきに取りに来る値が同じなら、読み直さない
        $before = $statusOf($representative);
        $this->actingAs($representative)->get('/dashboard')->assertOk()->assertSee('data-members="'.$before.'"', false);

        // 1人目が参加すると、値が変わる（画面はこれを見て読み直す）
        $this->service->join($first = User::factory()->create(['nickname' => 'ひとりめ']), $reservation);
        $afterFirst = $statusOf($representative);
        $this->assertNotSame($before, $afterFirst);
        $this->actingAs($representative)->get('/dashboard')->assertOk()
            ->assertSee('data-members="'.$afterFirst.'"', false)
            ->assertSee('ひとりめ様');
        // 同行者の画面も、同じグループなので同じ値
        $this->assertSame($afterFirst, $statusOf($first));

        // 1人抜けて、別の1人が入った（人数は同じ）ときも、気づける
        $this->service->leave($first, GameType::Darts);
        $this->service->join($second = User::factory()->create(['nickname' => 'ふたりめ']), $reservation);
        $afterSwap = $statusOf($representative);
        $this->assertNotSame($afterFirst, $afterSwap);

        // 代表者が先に退店して、同行者が新しい代表者になったときも、気づける
        $this->service->checkOutMember($reservation, $representative);
        $this->assertNotSame($afterSwap, $statusOf($second));
        $this->assertSame('', $statusOf($representative));
    }

    // ---- 入店照合 ----

    public function test_同行者の会員証_q_rでも組の整理券で入店できる(): void
    {
        $reservation = $this->ticket(3);
        $this->service->join($companion = User::factory()->create(['nickname' => 'どうこう']), $reservation);
        $this->actingAs(User::factory()->staff()->create());

        // 呼び出される前は、同行者のQRでも代表者のQRと同じ理由で断る
        $this->postJson('/staff/checkin', ['code' => $companion->qr_token])
            ->assertStatus(422)->assertJson(['ok' => false, 'message' => 'まだ呼び出されていません。']);

        $this->service->callNext(GameType::Darts);

        // 同行者のQRで照合すると、組の整理券（代表者の整理券）が入店になる。だれのQRだったかも出す
        $this->postJson('/staff/checkin', ['code' => $companion->qr_token])->assertOk()->assertJson([
            'ok' => true,
            'result' => 'entered',
            'message' => 'だいひょう様の組 いらっしゃいませ　台1へどうぞ',
            'detail' => "{$reservation->id}番・ダーツ・3名（同行者 どうこう様のQRで照合）。料金 300円（3名分）をお支払いください",
        ]);
        $this->assertSame(ReservationStatus::Entering, $reservation->fresh()->status);

        // 続けて代表者のQRを読んでも、二重には入店しない
        $this->postJson('/staff/checkin', ['code' => $reservation->user->qr_token])
            ->assertStatus(422)->assertJson(['message' => 'すでに入店しています。']);
    }

    public function test_代表者の会員証_q_rで照合したときの表示は今までどおり(): void
    {
        $reservation = $this->ticket(2);
        $this->service->join(User::factory()->create(), $reservation);
        $this->service->callNext(GameType::Darts);
        $this->actingAs(User::factory()->staff()->create());

        $this->postJson('/staff/checkin', ['code' => $reservation->user->qr_token])->assertOk()->assertJson([
            'message' => 'だいひょう様 いらっしゃいませ　台1へどうぞ',
            'detail' => "{$reservation->id}番・ダーツ・2名。料金 200円（2名分）をお支払いください",
        ]);
    }

    public function test_組が終わったり組から抜けたりした同行者の_q_rでは入店できない(): void
    {
        $reservation = $this->ticket(3);
        $this->service->join($stayed = User::factory()->create(), $reservation);
        $this->service->join($left = User::factory()->create(), $reservation);

        // 組から抜けた人のQRは、その組の整理券として扱わない
        $this->service->leave($left, GameType::Darts);
        $this->service->callNext(GameType::Darts);
        $this->assertTicketError('整理券をお持ちではありません。', fn () => $this->service->checkIn($left->qr_token));

        // 退店して組が終わったあとは、同行者のQRでも「退店済み」と理由を出す
        $this->service->checkIn($stayed->qr_token);
        $this->service->checkOut($reservation->fresh());
        $this->assertTicketError('退店済みの整理券です。', fn () => $this->service->checkIn($stayed->qr_token));
    }

    private function assertTicketError(string $message, callable $callback): void
    {
        try {
            $callback();
            $this->fail("TicketException（{$message}）が出なかった");
        } catch (TicketException $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }

    // ---- スタッフがメンバーを1人だけ退店にする（来ていない人・先に帰った人） ----

    public function test_スタッフは店舗画面で来ていない同行者だけを退店にできる(): void
    {
        $reservation = $this->ticket(3);
        $this->service->join(User::factory()->create(['nickname' => 'きたひと']), $reservation);
        $this->service->join($absent = User::factory()->create(['nickname' => 'こないひと']), $reservation);
        $oldToken = $reservation->fresh()->invite_token;
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($reservation->user->qr_token);

        $this->actingAs(User::factory()->staff()->create());
        $url = route('staff.members.checkout', [$reservation, $absent]);

        // 店舗画面のカードは「グループ」と出て、メンバー全員に「退店」ボタンが出る（代表者には「代表」）
        $this->get('/staff/board')->assertOk()
            ->assertSeeInOrder(['グループ', 'だいひょう様', '代表', 'きたひと様', 'こないひと様'])
            ->assertSee(route('staff.members.checkout', [$reservation, $reservation->user]), false)
            ->assertSee($url, false);

        // プレイ中でも、1人だけ退店にできる
        $this->post($url)->assertRedirect(route('staff.index'))
            ->assertSessionHas('status', "{$reservation->id}番の こないひと様を退店にしました（グループから外しました）。");

        $fresh = $reservation->fresh();
        $this->assertSame(['きたひと'], $fresh->companions->pluck('nickname')->all());
        $this->assertSame('だいひょう', $fresh->user->nickname);       // 代表者はそのまま
        $this->assertSame(ReservationStatus::Entering, $fresh->status); // 組の整理券はそのまま
        $this->assertNotSame($oldToken, $fresh->invite_token);          // 同行者用QRは作り直す
        $this->get('/staff/board')->assertDontSee('こないひと様');

        // 退店にした人は組と関係がなくなり、自分で整理券を受け取れる
        $this->assertNull($absent->currentTicket());
        $this->assertSame(ReservationStatus::Reserved, $this->service->create($absent, GameType::Billiards, 1)->status);
    }

    public function test_代表者だけを退店にするといちばん先に参加した同行者が代表者になる(): void
    {
        $reservation = $this->ticket(3);
        $representative = $reservation->user;
        $this->service->join($first = User::factory()->create(['nickname' => 'さきにきた']), $reservation);
        $this->service->join($second = User::factory()->create(['nickname' => 'あとからきた']), $reservation);
        $oldToken = $reservation->fresh()->invite_token;
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($first->qr_token);

        $this->actingAs(User::factory()->staff()->create());
        $this->post(route('staff.members.checkout', [$reservation, $representative]))
            ->assertRedirect(route('staff.index'))
            ->assertSessionHas('status', "{$reservation->id}番の代表 だいひょう様を退店にしました。新しい代表は さきにきた様です。");

        // 整理券（番号・状態）はそのまま、代表者だけが変わる
        $fresh = $reservation->fresh();
        $this->assertSame(ReservationStatus::Entering, $fresh->status);
        $this->assertTrue($fresh->user->is($first));
        $this->assertSame($first->id, $fresh->active_user_id);
        $this->assertSame(['あとからきた'], $fresh->companions->pluck('nickname')->all());
        $this->assertNotSame($oldToken, $fresh->invite_token);

        // 新しい代表者のマイページには、代表者として整理券が出る。同行者は新しい代表者の組に残る
        $this->assertTrue($first->activeReservations()->first()->is($reservation));
        $this->assertTrue($second->currentTicket()->is($reservation));
        $this->actingAs($second)->get('/dashboard')->assertOk()->assertSee('さきにきた様の組');

        // 退店した元の代表者は組と関係がなくなり、自分で整理券を受け取れる
        $this->assertNull($representative->currentTicket());
        $this->assertSame(ReservationStatus::Reserved, $this->service->create($representative, GameType::Billiards, 1)->status);

        // 新しい代表者の会員証QRでもう一度照合しても「すでに入店しています」（二重に入店しない）
        $this->assertTicketError('すでに入店しています。', fn () => $this->service->checkIn($first->qr_token));
    }

    public function test_入店したあとは同行者を追加できない(): void
    {
        $reservation = $this->ticket(4);
        $this->service->join(User::factory()->create(), $reservation);
        $this->service->callNext(GameType::Darts);

        // 呼び出し中（まだ入店前）なら、追加できる
        $this->service->join(User::factory()->create(), $reservation->fresh());

        $this->service->checkIn($reservation->user->qr_token);
        $fresh = $reservation->fresh();
        $this->assertSame(ReservationStatus::Entering, $fresh->status);

        // 代表者のマイページには、同行者用QRコードを出さず、理由を出す（まだ人数に空きがあっても）
        $this->actingAs($reservation->user)->get('/dashboard')->assertOk()
            ->assertSee('入店したため、同行者は追加できません。')
            ->assertDontSee('同行者用QRコードを表示する')
            ->assertDontSee(route('companions.show', $fresh->invite_token), false);

        // QRコードのURLを知っていても、参加画面で断る。通信を直接送っても参加にならない
        $this->actingAs($late = User::factory()->create());
        $this->get(route('companions.show', $fresh->invite_token))->assertOk()
            ->assertSee('この組はすでに入店しているため、同行者を追加できません。')
            ->assertDontSee('同行者として参加する</button>', false);
        $this->post(route('companions.store', $fresh->invite_token))->assertSessionHasErrors('ticket');
        $this->assertSame(2, $fresh->companions()->count());
        $this->assertNull($late->currentTicket());
    }

    public function test_到着済みで台を待っているあいだは同行者を追加できる(): void
    {
        // 満台で「到着済み」のあいだは、まだ入店していないので追加できる
        config(['ticket.tables.darts' => 1]);
        $reservation = $this->ticket(3);
        $other = $this->ticket(1, nickname: 'さきにはいるひと');
        $this->service->callNext(GameType::Darts); // この組を呼ぶ
        $this->service->callNext(GameType::Darts); // 次の組も呼ぶ（台は空いている）
        $this->service->checkIn($other->user->qr_token); // 次の組が先に来て、台が埋まる
        $this->assertSame(ReservationStatus::Arrived, $this->service->checkIn($reservation->user->qr_token)->status);

        $this->service->join($companion = User::factory()->create(), $reservation->fresh());
        $this->assertTrue($reservation->fresh()->companions->contains($companion));
    }

    public function test_入店から5分を過ぎたら代表者は同行者を外せない(): void
    {
        $this->freezeTime();
        $reservation = $this->ticket(3);
        $this->service->join($companion = User::factory()->create(['nickname' => 'どうこう']), $reservation);
        $removeUrl = route('companions.remove', $companion);

        // 入店前は「外す」が出る
        $this->actingAs($reservation->user)->get('/dashboard')->assertOk()->assertSee($removeUrl, false);

        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($reservation->user->qr_token);

        // 入店から5分以内は、まだ「外す」が出る
        $this->travel(4)->minutes();
        $this->get('/dashboard')->assertOk()->assertSee($removeUrl, false);

        // 5分を過ぎたら「外す」を出さない。通信を直接送っても、サーバー側で断る
        $this->travel(1)->minutes();
        $this->get('/dashboard')->assertOk()->assertSee('どうこう様')->assertDontSee($removeUrl, false);
        $this->delete($removeUrl)->assertSessionHasErrors([
            'ticket' => '入店から5分を過ぎたため、同行者を外せません。途中で帰る方がいるときは、スタッフにお声がけください。',
        ]);
        $this->assertTrue($reservation->fresh()->companions->contains($companion));

        // スタッフの「退店」なら外せる
        $this->actingAs(User::factory()->staff()->create());
        $this->post(route('staff.members.checkout', [$reservation, $companion]))->assertSessionHasNoErrors();
        $this->assertFalse($reservation->fresh()->companions->contains($companion));
    }

    public function test_途中退店があった整理券には同行者を追加できない(): void
    {
        $reservation = $this->ticket(4);
        $this->service->join(User::factory()->create(['nickname' => 'のこるひと']), $reservation);
        $this->service->join($leaving = User::factory()->create(['nickname' => 'かえるひと']), $reservation);
        $this->assertNull($reservation->fresh()->member_checked_out_at);

        // スタッフが1人だけ途中退店にする
        $this->actingAs(User::factory()->staff()->create());
        $this->post(route('staff.members.checkout', [$reservation, $leaving]))->assertRedirect(route('staff.index'));
        $fresh = $reservation->fresh();
        $this->assertNotNull($fresh->member_checked_out_at);

        // 代表者のマイページには、同行者用QRコードを出さず、理由を出す（まだ人数に空きがあっても）
        $this->actingAs($reservation->user)->get('/dashboard')->assertOk()
            ->assertSee('途中退店があったため、同行者は追加できません。')
            ->assertDontSee('同行者用QRコードを表示する')
            ->assertDontSee(route('companions.show', $fresh->invite_token), false);

        // 新しい同行者用QRコードのURLを知っていても、参加画面で断る。通信を直接送っても参加にならない
        $this->actingAs($newcomer = User::factory()->create());
        $this->get(route('companions.show', $fresh->invite_token))->assertOk()
            ->assertSee('この組は途中退店があったため、同行者を追加できません。')
            ->assertDontSee('同行者として参加する</button>', false);
        $this->post(route('companions.store', $fresh->invite_token))->assertSessionHasErrors('ticket');
        // 途中退店にした本人も、戻れない
        $this->assertTicketError('この組は途中退店があったため、同行者を追加できません。', fn () => $this->service->join($leaving, $fresh));
        $this->assertSame(['のこるひと'], $fresh->companions()->pluck('nickname')->all());
        $this->assertNull($newcomer->currentTicket());
    }

    public function test_代表者を途中退店にしたときも同行者を追加できなくなる(): void
    {
        $reservation = $this->ticket(4);
        $this->service->join($successor = User::factory()->create(['nickname' => 'つぎのだいひょう']), $reservation);

        $this->service->checkOutMember($reservation, $reservation->user);

        $fresh = $reservation->fresh();
        $this->assertNotNull($fresh->member_checked_out_at);
        // 新しい代表者のマイページにも、同行者用QRコードは出ない
        $this->actingAs($successor)->get('/dashboard')->assertOk()
            ->assertSee('途中退店があったため、同行者は追加できません。')
            ->assertDontSee('同行者用QRコードを表示する');
        $this->assertTicketError('この組は途中退店があったため、同行者を追加できません。',
            fn () => $this->service->join(User::factory()->create(), $fresh));
    }

    public function test_代表者が自分で同行者を外しただけなら同行者を追加できる(): void
    {
        // 途中退店はスタッフの操作だけ。参加をまちがえた人を代表者が外すのは、途中退店ではない
        $reservation = $this->ticket(3);
        $this->service->join($wrong = User::factory()->create(), $reservation);
        $this->service->removeCompanion($reservation->user, $wrong);

        $fresh = $reservation->fresh();
        $this->assertNull($fresh->member_checked_out_at);
        $this->service->join($right = User::factory()->create(), $fresh);
        $this->assertTrue($fresh->companions()->whereKey($right->id)->exists());
    }

    public function test_同行者がいないグループの代表者は1人だけ退店にできない(): void
    {
        $reservation = $this->ticket(1, nickname: 'ひとり');
        $this->actingAs(User::factory()->staff()->create());

        // ボタン自体を出さない（組全体の「退店」「不在」を使う）
        $this->get('/staff/board')->assertOk()->assertSee('ひとり様')
            ->assertDontSee(route('staff.members.checkout', [$reservation, $reservation->user]), false);

        // 通信を直接送っても、断る
        $this->post(route('staff.members.checkout', [$reservation, $reservation->user]))
            ->assertSessionHasErrors(['ticket' => '同行者がいない組です。組全体の「退店」か「不在」を使ってください。']);
        $this->assertTrue($reservation->fresh()->user->is($reservation->user));
    }

    public function test_スタッフが退店にできるのは終わっていない組のメンバーだけ(): void
    {
        $reservation = $this->ticket(3);
        $other = $this->ticket(2, nickname: 'べつのくみ');
        $this->service->join($companion = User::factory()->create(), $reservation);
        $this->service->join($otherCompanion = User::factory()->create(), $other);
        $this->actingAs(User::factory()->staff()->create());

        // ほかの組の同行者・代表者
        $this->post(route('staff.members.checkout', [$reservation, $otherCompanion]))
            ->assertSessionHasErrors(['ticket' => 'この組の同行者ではありません。']);
        $this->post(route('staff.members.checkout', [$reservation, $other->user]))
            ->assertSessionHasErrors(['ticket' => 'この組の同行者ではありません。']);

        // 終わった整理券
        $this->service->cancel($reservation->user, $reservation->game_type);
        $this->post(route('staff.members.checkout', [$reservation, $companion]))
            ->assertSessionHasErrors(['ticket' => '終わった整理券です。']);
        $this->assertTrue($reservation->fresh()->companions->contains($companion)); // 記録は残る
        $this->assertTrue($other->fresh()->companions->contains($otherCompanion));
    }

    public function test_スタッフ以外はメンバーを退店にする操作をできない(): void
    {
        $reservation = $this->ticket(2);
        $this->service->join($companion = User::factory()->create(), $reservation);

        foreach ([$reservation->user, $companion] as $user) {
            $this->actingAs($user)->post(route('staff.members.checkout', [$reservation, $companion]))->assertForbidden();
            $this->actingAs($user)->post(route('staff.members.checkout', [$reservation, $reservation->user]))->assertForbidden();
        }
        $this->assertTrue($reservation->fresh()->companions->contains($companion));
        $this->assertTrue($reservation->fresh()->user->is($reservation->user));
    }

    public function test_参加できないときは理由が出て参加にならない(): void
    {
        $reservation = $this->ticket(2);
        $url = $this->joinUrl($reservation);

        // 代表者本人
        $this->actingAs($reservation->user);
        $this->get($url)->assertOk()->assertSee('ご自身が受け取った整理券です')->assertDontSee('同行者として参加する');
        $this->post($url)->assertRedirect($url)->assertSessionHasErrors('ticket');

        // 自分の整理券を持っている人
        $other = $this->ticket(1, nickname: 'べつ');
        $this->actingAs($other->user);
        $this->get($url)->assertOk()->assertSee('ご自身のダーツの整理券をお持ちのため');

        // 人数分（2名の組なら1人）がすでに参加している
        $this->service->join(User::factory()->create(), $reservation);
        $this->actingAs(User::factory()->create());
        $this->get($url)->assertOk()->assertSee('この組の人数（2名）分の同行者が、すでに登録されています。');
        $this->post($url)->assertSessionHasErrors('ticket');

        // 無効なQR（でたらめな文字列・形がちがう文字列）
        $this->get(route('companions.show', str_repeat('a', 40)))->assertOk()->assertSee('この同行者用QRコードは無効です。');
        $this->get(route('companions.show', 'short'))->assertOk()->assertSee('この同行者用QRコードは無効です。');
        $this->post(route('companions.show', 'short'))->assertRedirect(route('companions.show', 'short'));

        $this->assertSame(1, $reservation->companions()->count());
    }

    public function test_ほかの組や終わった整理券には参加できない(): void
    {
        $first = $this->ticket(3);
        $second = $this->ticket(3, nickname: 'ほかのくみ');
        $companion = User::factory()->create();
        $this->service->join($companion, $first);

        $this->assertSame('すでにこの組の同行者として参加しています。', $this->service->joinBlockedReason($companion, $first));
        $this->assertSame('ダーツのほかの組に、同行者として参加しています。', $this->service->joinBlockedReason($companion, $second));

        // 終わった整理券
        $this->service->cancel($second->user, $second->game_type);
        $this->assertSame('この整理券は、すでに終了しています。', $this->service->joinBlockedReason(User::factory()->create(), $second->fresh()));
    }

    public function test_組の整理券が終わったら自分で整理券を受け取れる(): void
    {
        $reservation = $this->ticket(2);
        $companion = User::factory()->create();
        $this->service->join($companion, $reservation);

        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($reservation->user->qr_token);
        $this->service->checkOut($reservation);

        // 組は退店した → 制限はなくなる。参加の記録は残る
        $this->assertNull($companion->currentTicket());
        $this->assertTrue($companion->companionOf()->whereKey($reservation->id)->exists());
        $this->assertSame(ReservationStatus::Reserved, $this->service->create($companion, GameType::Billiards, 1)->status);
    }

    public function test_代表者が取り消したら同行者の制限もなくなる(): void
    {
        $reservation = $this->ticket(2);
        $companion = User::factory()->create();
        $this->service->join($companion, $reservation);

        $this->service->cancel($reservation->user, $reservation->game_type);

        $this->assertNull($companion->currentTicket());
        $this->assertSame(ReservationStatus::Reserved, $this->service->create($companion, GameType::Darts, 1)->status);
    }

    // ---- 抜ける・外す ----

    public function test_同行者は自分で抜けられるが入店から5分を過ぎたら抜けられない(): void
    {
        $this->freezeTime();
        $reservation = $this->ticket(3);
        $companion = User::factory()->create();
        $this->service->join($companion, $reservation);
        $this->actingAs($companion);

        $this->post('/companions/leave', ['game_type' => 'darts'])->assertRedirect(route('dashboard'))->assertSessionHas('status', '組から抜けました。');
        $this->assertNull($companion->currentTicket());
        $this->post('/companions/leave', ['game_type' => 'darts'])->assertSessionHasErrors('ticket');

        // プレイ中。入店から5分以内は、まだ抜けられる（ボタンが出る）
        $this->service->join($companion, $reservation);
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($reservation->user->qr_token);
        $this->get('/dashboard')->assertOk()->assertSee('プレイ中です')->assertSee('この組から抜ける');

        // 5分を過ぎたら抜けられない
        $this->travel(5)->minutes();
        $this->get('/dashboard')->assertOk()->assertDontSee('この組から抜ける');
        $this->post('/companions/leave', ['game_type' => 'darts'])
            ->assertSessionHasErrors(['ticket' => '入店から5分を過ぎたため、組から抜けられません。']);
        $this->assertTrue($reservation->companions()->whereKey($companion->id)->exists());
    }

    public function test_代表者は自分の組の同行者だけを外せる(): void
    {
        $reservation = $this->ticket(3);
        $companion = User::factory()->create(['nickname' => 'しらないひと']);
        $this->service->join($companion, $reservation);

        // ほかの人（別の組の代表者）は外せない
        $other = $this->ticket(2, nickname: 'ほかのだいひょう');
        $this->actingAs($other->user);
        $this->delete("/companions/{$companion->id}")->assertSessionHasErrors('ticket');
        $this->assertTrue($reservation->companions()->whereKey($companion->id)->exists());

        // 同行者本人も、この操作では外せない（自分で抜けるときは「この組から抜ける」）
        $this->actingAs($companion);
        $this->delete("/companions/{$companion->id}")->assertSessionHasErrors('ticket');

        // 代表者
        $this->actingAs($reservation->user);
        $this->get('/dashboard')->assertOk()->assertSee('しらないひと様')->assertSee('（1 / 2人）');
        $this->delete("/companions/{$companion->id}")
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'しらないひと様を、同行者から外しました。同行者用QRコードは新しいものに変わりました。');
        $this->assertSame(0, $reservation->companions()->count());
    }

    public function test_同行者を外す確認ダイアログはニックネームに記号があっても壊れない(): void
    {
        // 登録画面では記号を使えないが、ルールが変わっても JavaScript に入り込めないことを確かめる
        $reservation = $this->ticket(3);
        $this->service->join(User::factory()->create(['nickname' => "x');alert(1);//"]), $reservation);

        $html = $this->actingAs($reservation->user)->get('/dashboard')->assertOk()->getContent();

        // ' がそのまま（または &#039; として）JavaScript の文字列を閉じる形で出ていない
        $this->assertStringNotContainsString("confirm('x');alert(1)", html_entity_decode($html, ENT_QUOTES));
        $this->assertStringContainsString('onsubmit="return confirm(', $html);
    }

    public function test_外された人は古い同行者用_q_rで参加し直せない(): void
    {
        $reservation = $this->ticket(3);
        $stranger = User::factory()->create(['nickname' => 'しらないひと']);
        $friend = User::factory()->create(['nickname' => 'ともだち']);
        $this->service->join($friend, $reservation);
        $this->service->join($stranger, $reservation);
        $oldUrl = $this->joinUrl($reservation);

        $this->actingAs($reservation->user);
        $this->delete("/companions/{$stranger->id}")->assertSessionHas('status');

        // 同行者用QRコードの中身が作り直されている。マイページには新しいQRが出る
        $reservation->refresh();
        $this->assertNotSame($oldUrl, $this->joinUrl($reservation));
        $this->assertSame(40, strlen($reservation->invite_token));
        $this->get('/dashboard')->assertOk()->assertSee($this->joinUrl($reservation))->assertDontSee($oldUrl);

        // 外された人が、古いURLで参加し直そうとしても無効
        $this->actingAs($stranger);
        $this->get($oldUrl)->assertOk()->assertSee('この同行者用QRコードは無効です。');
        $this->post($oldUrl)->assertRedirect($oldUrl);
        $this->assertFalse($reservation->companions()->whereKey($stranger->id)->exists());

        // すでに参加している人は、そのまま
        $this->assertTrue($reservation->companions()->whereKey($friend->id)->exists());

        // 新しいURLなら、別の人が参加できる
        $this->assertNull($this->service->joinBlockedReason(User::factory()->create(), $reservation));
    }

    // ---- ログインしていない人 ----

    public function test_ログインしていない人はアカウント作成のあとで参加画面に戻る(): void
    {
        $reservation = $this->ticket(2);
        $url = $this->joinUrl($reservation);

        $this->get($url)->assertRedirect(route('register'));
        $this->get('/register')->assertOk()->assertSee('同行者として参加する画面に戻ります');

        $this->post('/register', ['nickname' => 'あたらしい', 'password' => 'test-pass-123', 'password_confirmation' => 'test-pass-123'])
            ->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('同行者として参加する');
    }

    public function test_ログインしていない人はログインのあとでも参加画面に戻る(): void
    {
        $reservation = $this->ticket(2);
        $url = $this->joinUrl($reservation);
        User::factory()->create(['nickname' => 'もってるひと', 'password' => 'test-pass-123']);

        $this->get($url)->assertRedirect(route('register'));
        $this->get('/login')->assertOk()->assertSee('同行者として参加する画面に戻ります');
        $this->post('/login', ['nickname' => 'もってるひと', 'password' => 'test-pass-123'])->assertRedirect($url);
    }

    public function test_スタッフは参加画面を開けない(): void
    {
        $reservation = $this->ticket(2);
        $this->actingAs(User::factory()->staff()->create());

        $this->get($this->joinUrl($reservation))->assertRedirect(route('staff.index'));
        $this->post($this->joinUrl($reservation))->assertRedirect(route('staff.index'));
        $this->assertSame(0, $reservation->companions()->count());
    }

    // ---- スコア入力 ----

    public function test_スコア入力ではプレイ中の組の同行者もボタンで選べる(): void
    {
        $reservation = $this->ticket(3);
        $companion = User::factory()->create(['nickname' => 'どうこう']);
        $notJoined = User::factory()->create(['nickname' => 'さんかしてない']);
        $this->service->join($companion, $reservation);
        $this->service->callNext(GameType::Darts);
        $this->service->checkIn($reservation->user->qr_token);

        $this->actingAs(User::factory()->staff()->create());
        $this->get('/staff/scores')->assertOk()
            ->assertSee('data-player-id="'.$reservation->user_id.'"', false)
            ->assertSee('data-player-id="'.$companion->id.'"', false)
            ->assertDontSee('data-player-id="'.$notJoined->id.'"', false)
            ->assertSeeInOrder(['だいひょう', 'どうこう']);

        $this->post('/staff/scores', ['player_id' => $companion->id, 'game' => DartsGame::Game301->value, 'rounds' => 7, 'remaining_points' => 0])
            ->assertSessionHas('status');
        $this->assertTrue(DartScore::firstOrFail()->user->is($companion));
    }

    // ---- 同時に操作したとき ----

    public function test_参加と整理券の受け取りは両立しない(): void
    {
        $reservation = $this->ticket(2);
        $user = User::factory()->create();

        // 先に同じゲームの自分の整理券を取ると、参加できない
        $this->service->create($user, GameType::Darts, 1);
        try {
            $this->service->join($user, $reservation);
            $this->fail('自分の整理券を持っているのに参加できてしまった');
        } catch (TicketException $e) {
            $this->assertStringContainsString('ご自身のダーツの整理券をお持ち', $e->getMessage());
        }

        // ほかのゲームの整理券を持っていても、参加できる
        $other = User::factory()->create();
        $this->service->create($other, GameType::Billiards, 1);
        $this->service->join($other, $reservation);

        // 先に参加すると、同じゲームの整理券を取れない
        $this->expectExceptionObject(new TicketException(ReservationService::COMPANION_CANNOT_TAKE));
        $this->service->create($other, GameType::Darts, 1);
    }
}
