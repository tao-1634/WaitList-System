<?php

namespace Tests\Feature;

use App\Enums\GameType;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationService;
use App\Services\VisitSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 画面（HTTP）まわりのテスト。ログイン・権限・入力チェックなど。
 */
class HttpTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function registration(array $override = []): array
    {
        return array_merge([
            'nickname' => 'たろう',
            'password' => 'test-pass-123',
            'password_confirmation' => 'test-pass-123',
        ], $override);
    }

    public function test_トップページは未ログインならアカウント作成へ移動する(): void
    {
        $this->get('/')->assertRedirect(route('register'));
        $this->get('/register')->assertOk()->assertSee('アカウント作成');
        $this->get('/login')->assertOk();
    }

    public function test_登録するとアカウントだけが作られログイン状態になる(): void
    {
        $this->post('/register', $this->registration())->assertRedirect(route('dashboard'));

        $user = User::where('nickname', 'たろう')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(UserRole::Guest, $user->role);
        $this->assertSame(40, strlen($user->qr_token));
        $this->assertNotSame('test-pass-123', $user->password); // ハッシュ化されている

        // 整理券は、登録しただけでは発行されない
        $this->assertSame(0, Reservation::count());

        // マイページに、会員証QR・整理券を受け取る画面へのボタン・ランキングへのリンクが出る
        $this->get('/dashboard')->assertOk()
            ->assertSee(route('ranking'))
            ->assertSee('<svg', false)
            ->assertSee(route('reservations.create'));
    }

    public function test_登録の入力チェック(): void
    {
        User::factory()->create(['nickname' => 'たろう']);

        $this->post('/register', $this->registration())->assertSessionHasErrors('nickname');
        $this->post('/register', $this->registration(['nickname' => '<script>']))->assertSessionHasErrors('nickname');
        $this->post('/register', $this->registration(['nickname' => 'a', 'password' => 'short', 'password_confirmation' => 'short']))->assertSessionHasErrors('password');
        $this->post('/register', $this->registration(['nickname' => 'b', 'password_confirmation' => 'different-pass']))->assertSessionHasErrors('password');

        $this->assertSame(1, User::count());
    }

    public function test_登録やログインに配列を送りつけても画面がエラーにならない(): void
    {
        // nickname[]=a のように、文字のはずの項目に配列を送る。
        // 入力エラーで元の画面に戻ったとき、その画面が500エラーにならないこと。
        $this->from('/register')
            ->post('/register', $this->registration(['nickname' => ['a', 'b']]))
            ->assertRedirect('/register')
            ->assertSessionHasErrors('nickname');
        $this->get('/register')->assertOk();

        $this->from('/login')
            ->post('/login', ['nickname' => ['a', 'b'], 'password' => 'test-pass-123'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('nickname');
        $this->get('/login')->assertOk();

        $this->assertSame(0, User::count());
    }

    public function test_登録でroleを送ってもスタッフにはなれない(): void
    {
        $this->post('/register', $this->registration(['role' => 'staff']));

        $this->assertSame(UserRole::Guest, User::where('nickname', 'たろう')->firstOrFail()->role);
    }

    public function test_受付時間外でもアカウントは作れるが整理券は発行できない(): void
    {
        config(['ticket.reception.always_open' => false, 'ticket.reception.periods' => []]);

        $this->post('/register', $this->registration())->assertRedirect(route('dashboard'));
        $this->assertSame(1, User::count());

        $this->get('/dashboard')->assertOk()->assertSee('受付時間外');
        $this->post('/reservations', ['game_type' => 'darts', 'party_size' => 1])->assertSessionHasErrors('ticket');
        $this->assertSame(0, Reservation::count());
    }

    public function test_整理券を受け取る前にいまの待ちが見える(): void
    {
        $service = app(ReservationService::class);
        $service->create(User::factory()->create(['nickname' => 'まちびと1']), GameType::Darts, 2);
        $service->create(User::factory()->create(['nickname' => 'まちびと2']), GameType::Darts, 3);

        $this->actingAs(User::factory()->create());

        // マイページの整理券カード。組数と人数だけで、待っている人の名前は出さない
        $this->get('/dashboard')->assertOk()
            ->assertSeeText('いまの待ち')
            ->assertSeeText('2組（5人）待ち')
            ->assertSeeText('待ちなし')
            ->assertDontSee('まちびと1')
            ->assertDontSee('まちびと2');

        // ゲームと人数を選ぶ画面でも、ゲームごとに出る
        $this->get('/reservations/create')->assertOk()
            ->assertSee('data-waiting-game="darts"', false)
            ->assertSeeText('2組（5人）待ち')
            ->assertSeeText('待ちなし')
            ->assertDontSee('まちびと1');
    }

    public function test_整理券は2段階で受け取る(): void
    {
        $this->actingAs($user = User::factory()->create());

        // マイページにはボタンだけ。ゲームや人数を選ぶ欄はない。会員証QRがボタンより上にある
        $this->get('/dashboard')->assertOk()
            ->assertSee(route('reservations.create'))
            ->assertDontSee('name="game_type"', false)
            ->assertSeeInOrder(['会員証QRコード', '整理券を受け取る']);

        // ボタンを押すと、ゲームと人数を選ぶ画面に移る。「戻る」でマイページに戻れる
        $this->get('/reservations/create')->assertOk()
            ->assertSee('name="game_type"', false)
            ->assertSee('この内容で整理券を受け取る')
            ->assertSee('戻る')
            ->assertSee(route('dashboard'));

        // 画面を開いただけでは、整理券は発行されない
        $this->assertSame(0, Reservation::count());

        // 選ばずに送ると、同じ画面に戻ってエラーが出る
        $this->from('/reservations/create')
            ->post('/reservations', ['party_size' => 2])
            ->assertRedirect('/reservations/create')
            ->assertSessionHasErrors('game_type');
        $this->assertSame(0, Reservation::count());

        // 「この内容で整理券を受け取る」を押して、はじめて発行される
        $this->post('/reservations', ['game_type' => 'darts', 'party_size' => 2])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', '整理券を発行しました。');
        $this->assertSame(1, $user->reservations()->count());

        // 整理券を持っているときは、整理番号が会員証QRより上。受け取る画面には、まだ持っていないミニゲームだけが出る
        $this->get('/dashboard')->assertOk()->assertSeeInOrder(['整理番号', '会員証QRコード', 'ミニゲームの整理券を受け取る']);
        $this->get('/reservations/create')->assertOk()
            ->assertSee('value="billiards"', false)
            ->assertDontSee('value="darts"', false);

        // ビリヤードを持っても、ほかのミニゲーム（テーブルサッカー・エアホッケー）はまだ受け取れる。マイページには残りの種類を名前で出す
        $this->post('/reservations', ['game_type' => 'billiards', 'party_size' => 1])->assertRedirect(route('dashboard'));
        $this->get('/dashboard')->assertOk()
            ->assertSee('ダーツの整理券')
            ->assertSee('ビリヤードの整理券')
            ->assertSee('テーブルサッカー・エアホッケーの整理券を受け取る')
            ->assertSee(route('reservations.create'));
        $this->get('/reservations/create')->assertOk()
            ->assertSee('value="table_soccer"', false)
            ->assertDontSee('value="billiards"', false);

        // 全部持ったら、受け取る画面を開いても、マイページに戻される
        $this->post('/reservations', ['game_type' => 'table_soccer', 'party_size' => 1])->assertRedirect(route('dashboard'));
        $this->post('/reservations', ['game_type' => 'air_hockey', 'party_size' => 1])->assertRedirect(route('dashboard'));
        $this->get('/dashboard')->assertOk()->assertDontSee(route('reservations.create'));
        $this->get('/reservations/create')
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('ticket');
    }

    public function test_整理券を受け取る画面は受付時間外なら発行の欄を出さない(): void
    {
        config(['ticket.reception.always_open' => false, 'ticket.reception.periods' => []]);
        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')->assertOk()->assertSee('受付時間外')->assertDontSee(route('reservations.create'));
        $this->get('/reservations/create')->assertOk()->assertSee('受付時間外')->assertDontSee('name="game_type"', false);
    }

    public function test_ミニゲームは別の整理券で受け取れて1回の時間が出る(): void
    {
        $this->actingAs($user = User::factory()->create());

        // 初期設定はダーツとミニゲーム3種類（ビリヤード・テーブルサッカー・エアホッケー）。種類を分けない昔の「ミニゲーム」は出さない
        $this->get('/reservations/create')->assertOk()
            ->assertSeeInOrder(['value="darts"', 'value="billiards"', 'value="table_soccer"', 'value="air_hockey"'], false)
            ->assertSee('data-max-party="2"', false)
            ->assertSee('MINIGAME・1台・最大2人・1回30分・1人100円')
            ->assertSee('ミニゲームの整理券は1人1枚まで')
            ->assertDontSee('value="minigame"', false);
        $this->get('/dashboard')->assertOk()->assertSee('ダーツ・ミニゲーム');

        $this->post('/reservations', ['game_type' => 'minigame', 'party_size' => 1])->assertSessionHasErrors('game_type');
        // テーブルサッカーは2人まで
        $this->from('/reservations/create')->post('/reservations', ['game_type' => 'table_soccer', 'party_size' => 3])
            ->assertRedirect('/reservations/create')
            ->assertSessionHasErrors(['ticket' => 'テーブルサッカーの人数は1〜2人で指定してください。']);
        $this->post('/reservations', ['game_type' => 'billiards', 'party_size' => 2])->assertRedirect(route('dashboard'));
        $ticket = $user->reservations()->sole();
        $this->assertSame(GameType::Billiards, $ticket->game_type);

        // 入店させると、店舗画面に終了予定（入店＋30分）が出る。過ぎたら知らせる
        $service = app(ReservationService::class);
        $this->travelTo(now()->setTime(11, 0));
        $service->callNext(GameType::Billiards);
        $service->checkIn((string) $ticket->id);

        $this->get('/dashboard')->assertOk()->assertSee('プレイ中です')->assertSee('11:30ごろに終了します');

        $this->actingAs(User::factory()->staff()->create());
        $this->get('/staff')->assertOk()->assertSeeInOrder(['ダーツ', 'ミニゲーム'])
            ->assertSee('11:30 終了予定')
            ->assertDontSee('時間を過ぎています');

        $this->travelTo(now()->setTime(11, 31));
        $this->get('/staff')->assertOk()->assertSee('時間を過ぎています');
    }

    public function test_ダーツは1組1回だけ延長できて人数分の追加料金を記録する(): void
    {
        $service = app(ReservationService::class);
        $guest = User::factory()->create();
        $ticket = $service->create($guest, GameType::Darts, 3);
        $staff = User::factory()->staff()->create();
        $this->actingAs($staff);

        // プレイ中でないと延長できない
        $this->post("/staff/reservations/{$ticket->id}/extend")->assertSessionHasErrors('ticket');

        $service->callNext(GameType::Darts);
        $service->checkIn($guest->qr_token);

        // 店舗画面に、人数分の追加料金（3名 × 100円）つきの延長ボタンが出る
        $this->get('/staff')->assertOk()->assertSee('延長 +300円');

        $this->post("/staff/reservations/{$ticket->id}/extend")->assertRedirect(route('staff.index'))
            ->assertSessionHas('status', "{$ticket->id}番を1ゲーム延長しました。お客様から追加料金 300円（3名）を集金してください。");
        $ticket->refresh();
        $this->assertNotNull($ticket->extended_at);
        $this->assertSame(300, $ticket->extension_fee);

        // 延長は1回まで。ボタンも消えて、延長済みと金額が出る
        $this->post("/staff/reservations/{$ticket->id}/extend")->assertSessionHasErrors('ticket');
        $this->get('/staff')->assertOk()->assertDontSee('延長 +300円')->assertSee('延長済み・追加料金 300円');

        // あとで料金の設定を変えても、記録した金額は変わらない。集計に延長の組数と料金の合計が出る
        config(['ticket.extension_fee_per_person.darts' => 200]);
        $service->checkOut($ticket);
        $row = app(VisitSummary::class)->rows()->firstWhere('game', GameType::Darts);
        $this->assertSame(1, $row['extended']);
        $this->assertSame(300, $row['extension_fees']);
        $this->get('/staff/summary')->assertOk()->assertSee('延長料金')->assertSee('300円');

        // 参加者の画面にも、延長したことが出る（プレイ中のあいだ）
        $other = User::factory()->create();
        $second = $service->create($other, GameType::Darts, 1);
        $service->callNext(GameType::Darts);
        $service->checkIn($other->qr_token);
        $service->extend($second);
        $this->actingAs($other)->get('/dashboard')->assertOk()->assertSee('1ゲーム延長しました（追加料金 200円）');
    }

    public function test_プレイ中に1人退店したら延長料金が残った人数分になる(): void
    {
        $service = app(ReservationService::class);
        $guest = User::factory()->create();
        $ticket = $service->create($guest, GameType::Darts, 3);
        $service->join(User::factory()->create(), $ticket);
        $service->join($leaving = User::factory()->create(['nickname' => 'さきにかえる']), $ticket);
        $service->callNext(GameType::Darts);
        $service->checkIn($guest->qr_token);
        $this->actingAs(User::factory()->staff()->create());
        $this->get('/staff')->assertOk()->assertSee('延長 +300円');

        // 3名で入店したあと、1人だけ先に帰った
        $this->travel(10)->minutes();
        $this->post(route('staff.members.checkout', [$ticket, $leaving]))->assertSessionHasNoErrors();
        $ticket->refresh();
        $this->assertSame(2, $ticket->party_size);
        // 入店のときに受け取った料金（3名分）は、記録したまま変えない
        $this->assertSame(300, $ticket->entry_fee);
        // マイページの「1人あたり」は、300円 ÷ 2名 にならないように出さない
        $this->actingAs($guest)->get('/dashboard')->assertOk()->assertSee('2名・料金 300円')->assertDontSee('1人150円');
        $this->actingAs(User::factory()->staff()->create());

        // 延長ボタンと確認の文が、残った2名分（2名 × 100円）になる
        $this->get('/staff')->assertOk()
            ->assertSee('延長 +200円')->assertDontSee('延長 +300円')
            ->assertSee(\Illuminate\Support\Js::from("{$ticket->id}番を1ゲーム延長します。追加料金は 200円（2名 × 100円）です。お客様から集金しましたか？")->toHtml(), false);
        $this->post("/staff/reservations/{$ticket->id}/extend")
            ->assertSessionHas('status', "{$ticket->id}番を1ゲーム延長しました。お客様から追加料金 200円（2名）を集金してください。");
        $this->assertSame(200, $ticket->fresh()->extension_fee);
    }

    public function test_延長したあとに1人退店しても受け取った延長料金は変えない(): void
    {
        $service = app(ReservationService::class);
        $guest = User::factory()->create();
        $ticket = $service->create($guest, GameType::Darts, 2);
        $service->join($leaving = User::factory()->create(), $ticket);
        $service->callNext(GameType::Darts);
        $service->checkIn($guest->qr_token);
        $service->extend($ticket);

        $this->actingAs(User::factory()->staff()->create());
        $this->post(route('staff.members.checkout', [$ticket, $leaving]))->assertSessionHasNoErrors();
        $ticket->refresh();
        $this->assertSame(1, $ticket->party_size);
        $this->assertSame(200, $ticket->extension_fee);
        $this->get('/staff')->assertOk()->assertSee('延長済み・追加料金 200円')->assertDontSee('延長 +');
    }

    public function test_入店前に1人退店したら入店料金も残った人数分になる(): void
    {
        $service = app(ReservationService::class);
        $guest = User::factory()->create();
        $ticket = $service->create($guest, GameType::Darts, 3);
        $service->join($absent = User::factory()->create(), $ticket);
        $this->actingAs(User::factory()->staff()->create());

        // 来ていない同行者を、呼び出す前に外した
        $this->post(route('staff.members.checkout', [$ticket, $absent]))->assertSessionHasNoErrors();
        $this->travel(10)->minutes();
        $service->callNext(GameType::Darts);
        $entered = $service->checkIn($guest->qr_token);
        $this->assertSame(2, $entered->fresh()->party_size);
        $this->assertSame(200, $entered->fresh()->entry_fee);

        // マイページの「1人あたり」も、残った人数で割った金額
        $this->actingAs($guest)->get('/dashboard')->assertOk()->assertSee('2名・料金 200円（1人100円）');
    }

    public function test_ダーツもミニゲームも1人100円で入店のときに人数分を記録して集計する(): void
    {
        $service = app(ReservationService::class);
        $guest = User::factory()->create();
        $this->actingAs($guest);

        // 整理券の選択肢に1人あたりの料金が出る
        $this->get('/reservations/create')->assertOk()
            ->assertSee('MINIGAME・2台・最大4人・1回30分・1人100円')
            ->assertSee('DARTS・最大4人・1人100円')
            ->assertSee('料金は人数分');
        $ticket = $service->create($guest, GameType::Billiards, 3);
        // マイページには組の合計（人数 × 1人あたり）が出る
        $this->get('/dashboard')->assertOk()->assertSee('ビリヤード・3名・料金 300円（1人100円）');

        // 入店照合で、受け取る金額（人数分）が出る
        $service->callNext(GameType::Billiards);
        $this->actingAs(User::factory()->staff()->create());
        $this->postJson('/staff/checkin', ['code' => $guest->qr_token])->assertOk()
            ->assertJson(['result' => 'entered'])
            ->assertJsonPath('detail', "{$ticket->id}番・ビリヤード・3名。料金 300円（3名分）をお支払いください");
        $this->assertSame(300, $ticket->fresh()->entry_fee);
        $this->get('/staff')->assertOk()->assertSee('料金 300円');

        // ダーツも1人100円
        $darts = $service->create($other = User::factory()->create(), GameType::Darts, 2);
        $service->callNext(GameType::Darts);
        $service->checkIn($other->qr_token);
        $this->assertSame(200, $darts->fresh()->entry_fee);

        // 入店のあとで設定を変えても、記録した金額は変わらない
        config(['ticket.entry_fee_per_person.billiards' => 500]);
        $this->actingAs($guest)->get('/dashboard')->assertOk()->assertSee('料金 300円（1人100円）');

        $this->assertSame(300, app(VisitSummary::class)->rows()->firstWhere('game', GameType::Billiards)['entry_fees']);
        $this->assertSame(200, app(VisitSummary::class)->rows()->firstWhere('game', GameType::Darts)['entry_fees']);
        $this->actingAs(User::factory()->staff()->create())->get('/staff/summary')->assertOk()->assertSee('料金');
    }

    public function test_料金を0にしたゲームは料金を出さず記録もしない(): void
    {
        config(['ticket.entry_fee_per_person.darts' => 0]);
        $service = app(ReservationService::class);
        $guest = User::factory()->create();
        $this->actingAs($guest);

        $this->get('/reservations/create')->assertOk()->assertSee('DARTS・最大4人</span>', false);
        $ticket = $service->create($guest, GameType::Darts, 2);
        $this->get('/dashboard')->assertOk()->assertSee('ダーツ・2名</span>', false);

        $service->callNext(GameType::Darts);
        $service->checkIn($guest->qr_token);
        $this->assertNull($ticket->fresh()->entry_fee);
    }

    public function test_ミニゲームは延長できない(): void
    {
        $service = app(ReservationService::class);
        $guest = User::factory()->create();
        $ticket = $service->create($guest, GameType::Billiards, 1);
        $service->callNext(GameType::Billiards);
        $service->checkIn($guest->qr_token);

        $this->actingAs(User::factory()->staff()->create());
        $this->get('/staff')->assertOk()->assertDontSee('延長 +');
        $this->post("/staff/reservations/{$ticket->id}/extend")->assertSessionHasErrors('ticket');
        $this->assertNull($ticket->fresh()->extended_at);
    }

    public function test_出店しないゲームは選べず残っている整理券だけ店舗画面に出る(): void
    {
        // ビリヤードの整理券が、設定を変える前に1枚だけ発行済み
        config(['ticket.games' => ['darts', 'billiards']]);
        $leftover = app(ReservationService::class)->create(User::factory()->create(['nickname' => 'のこり']), GameType::Billiards, 1);

        config(['ticket.games' => ['darts']]);
        $this->actingAs($user = User::factory()->create());

        // 店の名前・選択肢からほかのゲームが消え、ダーツが最初から選ばれている
        $this->get('/dashboard')->assertOk()->assertDontSee('ビリヤード')->assertDontSee('ミニゲーム');
        $this->get('/reservations/create')->assertOk()
            ->assertSee('value="darts" required', false)
            ->assertSee('checked', false)
            ->assertDontSee('value="billiards"', false)
            ->assertDontSee('value="billiards"', false);

        // 古い画面から送られてきても、出店していないゲームの整理券は発行しない
        $this->from('/reservations/create')
            ->post('/reservations', ['game_type' => 'billiards', 'party_size' => 1])
            ->assertSessionHasErrors('game_type');
        $this->assertSame(0, $user->reservations()->count());

        $this->post('/reservations', ['game_type' => 'darts', 'party_size' => 1])->assertRedirect(route('dashboard'));
        $this->assertSame(1, $user->reservations()->count());

        // 店舗画面：残っているビリヤードの整理券は、片付けられるように出す
        $this->actingAs(User::factory()->staff()->create());
        $this->get('/staff')->assertOk()->assertSee('ビリヤード')->assertSee('のこり様');

        // 片付け終わったら、ビリヤードの欄は消える
        app(ReservationService::class)->cancel($leftover->user, $leftover->game_type);
        $this->get('/staff')->assertOk()->assertDontSee('ビリヤード');
    }

    public function test_出店ゲームの設定がまちがっていても全部のゲームを受け付ける(): void
    {
        config(['ticket.games' => ['typo']]);

        $this->assertSame([GameType::Darts, GameType::Billiards, GameType::TableSoccer, GameType::AirHockey], GameType::enabled());
        $this->assertSame('ダーツ＆ミニゲーム', GameType::shopName());
    }

    public function test_整理券を受け取る画面は参加者だけが開ける(): void
    {
        $this->get('/reservations/create')->assertRedirect(route('login'));

        $this->actingAs(User::factory()->staff()->create());
        $this->get('/reservations/create')->assertRedirect(route('staff.index'));
    }

    public function test_ログインとログアウト(): void
    {
        $user = User::factory()->create(['nickname' => 'hanako', 'password' => 'test-pass-123']);

        $this->post('/login', ['nickname' => 'hanako', 'password' => 'wrong-password'])->assertSessionHasErrors('nickname');
        $this->assertGuest();

        $this->post('/login', ['nickname' => 'hanako', 'password' => 'test-pass-123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_参加者はログイン状態が保持されスタッフは保持されない(): void
    {
        $cookie = Auth::guard()->getRecallerName();

        // 登録したとき
        $this->post('/register', $this->registration())->assertCookie($cookie);
        $this->post('/logout');

        // ログインしたとき
        $this->post('/login', ['nickname' => 'たろう', 'password' => 'test-pass-123'])->assertCookie($cookie);
        $this->assertNotNull(User::where('nickname', 'たろう')->value('remember_token'));
        $this->post('/logout');

        // スタッフ
        User::factory()->staff()->create(['nickname' => 'staff01', 'password' => 'test-staff-pass-1']);
        $this->post('/login', ['nickname' => 'staff01', 'password' => 'test-staff-pass-1'])
            ->assertRedirect(route('staff.index'))
            ->assertCookieMissing($cookie);
    }

    public function test_保持の有効期間は3日間(): void
    {
        $this->freezeTime();

        $cookie = $this->post('/register', $this->registration())
            ->getCookie(Auth::guard()->getRecallerName());

        $this->assertSame(now()->addDays(3)->getTimestamp(), $cookie->getExpiresTime());
    }

    public function test_ログインを5回まちがえると一時的にロックされる(): void
    {
        User::factory()->create(['nickname' => 'hanako', 'password' => 'test-pass-123']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['nickname' => 'hanako', 'password' => 'wrong-password']);
        }

        // 正しいパスワードでも、ロック中は入れない
        $this->post('/login', ['nickname' => 'hanako', 'password' => 'test-pass-123'])->assertSessionHasErrors('nickname');
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post('/login', ['nickname' => 'hanako', 'password' => 'test-pass-123'])->assertRedirect(route('dashboard'));
    }

    public function test_ニックネームの書き方を変えてもログインの回数制限をすり抜けられない(): void
    {
        // MySQLは、大文字と小文字・全角と半角などを「同じ文字」として照合する（照合順序 utf8mb4_unicode_ci）。
        // そのため、staff01 のアカウントには ｓｔａｆｆ０１ や STAFF01 と打ってもログインできる。
        // 回数を「打たれた文字」ごとに数えていると、書き方を変えるたびに5回ずつ試せてしまう。
        //
        // ふだんのテスト（SQLite）は文字を厳密に比べるので、ｓｔａｆｆ０１ は「存在しない別の人」になり、この問題は起きない。
        // そのため、MySQLで実行したときだけ確かめる。
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('MySQLの文字の比べ方（照合順序）に関するテストなので、MySQLで実行したときだけ確かめる。');
        }

        User::factory()->staff()->create(['nickname' => 'staff01', 'password' => 'correct-staff-pass-1']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['nickname' => 'staff01', 'password' => 'wrong-password']);
        }

        // ロック中は、どの書き方でも、正しいパスワードでも入れない
        foreach (['staff01', 'ｓｔａｆｆ０１', 'STAFF01', 'Staff01'] as $variant) {
            $this->post('/login', ['nickname' => $variant, 'password' => 'correct-staff-pass-1'])
                ->assertSessionHasErrors('nickname');
            $this->assertGuest();
        }

        // 書き方を変えながら間違え続けても、同じアカウントへの試行として合算される
        $this->travel(61)->seconds();
        foreach (['ｓｔａｆｆ０１', 'STAFF01', 'Staff01', 'sTAFF01', 'staff01'] as $variant) {
            $this->post('/login', ['nickname' => $variant, 'password' => 'wrong-password']);
        }
        $this->post('/login', ['nickname' => 'staff01', 'password' => 'correct-staff-pass-1'])
            ->assertSessionHasErrors('nickname');
        $this->assertGuest();

        // ロックが明ければ、ログインできる
        $this->travel(61)->seconds();
        $this->post('/login', ['nickname' => 'staff01', 'password' => 'correct-staff-pass-1'])
            ->assertRedirect(route('staff.index'));
    }

    public function test_未ログインでは参加者画面も店舗画面も開けない(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get('/staff')->assertRedirect(route('login'));
        $this->post('/staff/call/darts')->assertRedirect(route('login'));
    }

    public function test_参加者は店舗画面を開けず操作もできない(): void
    {
        $guest = User::factory()->create();
        app(ReservationService::class)->create($guest, GameType::Darts, 1);

        $this->actingAs($guest);
        $this->get('/staff')->assertForbidden();
        $this->get('/staff/board')->assertForbidden();
        $this->get('/staff/scan')->assertForbidden();
        $this->get('/staff/scan/full')->assertForbidden();
        $this->post('/staff/call/darts')->assertForbidden();
        $this->postJson('/staff/checkin', ['code' => $guest->qr_token])->assertForbidden();

        $this->assertSame(ReservationStatus::Reserved, $guest->activeReservations()->first()->status);
    }

    public function test_参加者の発行と取り消しと状態の取得(): void
    {
        $this->actingAs($user = User::factory()->create());

        $this->get('/dashboard/status')->assertOk()->assertExactJson(['state' => '', 'members' => '', 'tickets' => []]);

        $this->post('/reservations', ['game_type' => 'billiards', 'party_size' => 3])->assertRedirect(route('dashboard'));
        $ticket = $user->reservations()->sole();
        $this->get('/dashboard/status')->assertJson([
            'state' => "{$ticket->id}:reserved",
            'tickets' => [['id' => $ticket->id, 'game' => 'billiards', 'status' => 'reserved', 'waiting_ahead' => 0]],
        ]);

        // 同じゲームの2枚目は取れない
        $this->post('/reservations', ['game_type' => 'billiards', 'party_size' => 1])->assertSessionHasErrors('ticket');
        $this->assertSame(1, Reservation::count());
        // ミニゲームでも、種類が違えば受け取れる（ビリヤードを待ちながらエアホッケー）
        $this->get('/reservations/create')->assertOk()->assertSee('エアホッケー')->assertDontSee('value="billiards"', false);
        $this->post('/reservations', ['game_type' => 'air_hockey', 'party_size' => 1])->assertRedirect(route('dashboard'));
        $this->assertSame(2, Reservation::count());
        $this->post('/reservations/cancel', ['game_type' => 'air_hockey'])->assertRedirect(route('dashboard'));

        // ゲームを指定しない取り消しは、何もしない
        $this->post('/reservations/cancel')->assertSessionHasErrors('ticket');
        $this->post('/reservations/cancel', ['game_type' => 'darts'])->assertSessionHasErrors('ticket');
        $this->assertSame(ReservationStatus::Reserved, $ticket->fresh()->status);

        $this->post('/reservations/cancel', ['game_type' => 'billiards'])->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'ビリヤードの整理券を取り消しました。');
        $this->assertSame(ReservationStatus::Cancel, $ticket->fresh()->status);
        $this->get('/dashboard')->assertOk()->assertSee('取り消しました');
    }

    public function test_店舗スタッフの一連の操作(): void
    {
        $guest = User::factory()->create(['nickname' => 'じろう']);
        $reservation = app(ReservationService::class)->create($guest, GameType::Darts, 2);

        $this->actingAs(User::factory()->staff()->create());

        // スタッフが参加者画面を開くと、店舗画面へ移動する
        $this->get('/dashboard')->assertRedirect(route('staff.index'));

        $this->get('/staff')->assertOk()->assertSee('じろう様');
        // 入店照合の画面には、結果を出すポップアップと、カメラの切り替えボタンがある
        $this->get('/staff/scan')->assertOk()
            ->assertSee('id="scan-dialog"', false)
            ->assertSee('id="camera-switch"', false)
            ->assertSee(route('staff.scan.full'), false);
        // スキャン専用の画面：開いたらすぐカメラを起動する目印（data-fullscreen）と、同じポップアップ・入力欄がある。
        // ヘッダーやメニューは出さない
        $this->get('/staff/scan/full')->assertOk()
            ->assertSee('data-fullscreen', false)
            ->assertSee('id="scan-dialog"', false)
            ->assertSee('action="'.route('staff.checkin').'"', false)
            ->assertDontSee('aria-label="スタッフメニュー"', false)
            // 全画面ボタンと、全画面にできない端末（iPhone）向けの案内。ホーム画面に追加したときは、この画面を開く専用の manifest
            ->assertSee('id="fullscreen-toggle"', false)
            ->assertSee('id="fullscreen-help"', false)
            ->assertSee(asset('scan.webmanifest'), false)
            ->assertDontSee(asset('site.webmanifest'), false);
        // ほかの画面は、ふつうの manifest のまま
        $this->get('/staff/scan')->assertSee(asset('site.webmanifest'), false);

        // 呼び出す前に読み取るとエラー
        $this->postJson('/staff/checkin', ['code' => $guest->qr_token])
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'message' => 'まだ呼び出されていません。']);

        $this->post('/staff/call/darts')->assertRedirect(route('staff.index'))->assertSessionHas('status');
        $this->assertSame(ReservationStatus::Calling, $reservation->fresh()->status);

        // 順番待ちのお客様がもういないので、もう一度呼び出すとエラー
        $this->post('/staff/call/darts')->assertSessionHasErrors('ticket');
        // 存在しないゲームは 404
        $this->post('/staff/call/golf')->assertNotFound();

        $this->postJson('/staff/checkin', ['code' => $guest->qr_token])
            ->assertOk()
            ->assertJson(['ok' => true, 'message' => 'じろう様 いらっしゃいませ　台1へどうぞ', 'table' => 1]);
        $this->assertSame(ReservationStatus::Entering, $reservation->fresh()->status);

        $this->get('/staff/board')->assertOk()->assertSee('退店');
        $this->post("/staff/reservations/{$reservation->id}/checkout")->assertRedirect(route('staff.index'));
        $this->assertSame(ReservationStatus::Leaving, $reservation->fresh()->status);
    }

    public function test_入店照合のエラーは状況に合った日本語で出る(): void
    {
        config(['ticket.tables.darts' => 1]);
        $service = app(ReservationService::class);
        $guest = User::factory()->create(['nickname' => 'たろう']);
        $noTicket = User::factory()->create();
        $staff = User::factory()->staff()->create();
        $this->actingAs($staff);

        $scan = fn (mixed $code) => $this->postJson('/staff/checkin', ['code' => $code])->assertStatus(422)->assertJson(['ok' => false]);

        // この店の会員証ではないQR（ほかのサイトのURLなど）
        $scan('https://example.com/')->assertJson(['message' => '無効なQRコードです。']);
        // 長すぎる・文字ではない など、入力チェックで止まるもの（英語のメッセージをそのまま出さない）
        $scan('https://example.com/'.str_repeat('a', 200))->assertJson(['message' => '無効なQRコードです。']);
        $scan(['a', 'b'])->assertJson(['message' => '無効なQRコードです。']);
        $scan('')->assertJson(['message' => 'QRコードを読み取るか、整理番号を入力してください。']);

        // 存在しない整理番号
        $scan('999')->assertJson(['message' => '999番の整理券はありません。']);
        // 会員証は本物だが、整理券を持っていない
        $scan($noTicket->qr_token)->assertJson(['message' => '整理券をお持ちではありません。']);

        // 整理券の状態ごと
        $ticket = $service->create($guest, GameType::Darts, 1);
        $scan($guest->qr_token)->assertJson(['message' => 'まだ呼び出されていません。']);

        $service->callNext(GameType::Darts);
        $this->postJson('/staff/checkin', ['code' => $guest->qr_token])->assertOk();
        $scan($guest->qr_token)->assertJson(['message' => 'すでに入店しています。']);

        $service->checkOut($ticket);
        $scan($guest->qr_token)->assertJson(['message' => '退店済みの整理券です。']);
        $scan((string) $ticket->id)->assertJson(['message' => '退店済みの整理券です。']);

        // 30分を過ぎて不在になったとき
        $second = $service->create($guest, GameType::Darts, 1);
        $service->callNext(GameType::Darts);
        $this->travel(31)->minutes();
        $scan($guest->qr_token)->assertJson(['message' => '呼び出しから時間が過ぎたため、取り消された整理券です。']);
        $this->assertSame(ReservationStatus::Absence, $second->fresh()->status);

        // 本人が取り消したとき
        $third = $service->create($guest, GameType::Darts, 1);
        $service->cancel($guest, GameType::Darts);
        $scan((string) $third->id)->assertJson(['message' => '取り消された整理券です。']);
    }

    public function test_スコア入力の_q_r読み取りのエラーも日本語で出る(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        foreach (['https://example.com/', 'https://example.com/'.str_repeat('a', 200), ['a']] as $code) {
            $this->postJson('/staff/scores/player', ['code' => $code])
                ->assertStatus(422)
                ->assertJson(['ok' => false, 'message' => '無効なQRコードです。']);
        }
    }

    public function test_遅れて来たお客様の一連の流れ(): void
    {
        config(['ticket.tables.darts' => 1]);

        $service = app(ReservationService::class);
        $late = User::factory()->create(['nickname' => 'おくれ']);
        $quick = User::factory()->create(['nickname' => 'はやい']);
        $lateTicket = $service->create($late, GameType::Darts, 2);
        $quickTicket = $service->create($quick, GameType::Darts, 1);

        $staff = User::factory()->staff()->create();
        $this->actingAs($staff);

        // 1組目を呼び出す。まだ来ていなくても、2組目を呼び出せる
        $this->post('/staff/call/darts')->assertSessionHas('status');
        // まだ来ていないお客様がいるときは、確認のダイアログ付きのボタンになる
        $this->get('/staff')->assertOk()->assertSee('まだ来ていないお客様がいます');
        $this->post('/staff/call/darts')->assertSessionHas('status');
        $this->assertSame(2, Reservation::where('status', ReservationStatus::Calling)->count());

        // 2組目が先に来て入店
        $this->postJson('/staff/checkin', ['code' => $quick->qr_token])
            ->assertOk()->assertJson(['ok' => true, 'result' => 'entered']);

        // 1組目が遅れて来た → 満台なので、入店ではなく「到着の記録」になる
        $this->postJson('/staff/checkin', ['code' => $late->qr_token])
            ->assertOk()
            ->assertJson(['ok' => true, 'result' => 'waiting', 'message' => 'おくれ様 満台のためお待ちください']);
        $this->assertSame(ReservationStatus::Arrived, $lateTicket->fresh()->status);

        // 店舗画面に「到着済み」として出る。満台のあいだは入店させられない
        $this->get('/staff/board')->assertOk()->assertSee('到着済み')->assertSee('入店させる');
        $this->post("/staff/reservations/{$lateTicket->id}/enter")->assertSessionHasErrors('ticket');

        // 本人の画面は「到着を確認しました」になり、30分のカウントダウンは出ない
        $this->actingAs($late);
        $this->get('/dashboard/status')->assertJsonPath('tickets.0.status', 'arrived')->assertJsonPath('tickets.0.waiting_ahead', null);
        $this->get('/dashboard')->assertOk()
            ->assertSee('到着を確認しました')
            ->assertDontSee('お呼び出し済みです')
            ->assertDontSee('data-deadline', false);
        // 到着済みになったら、取り消しボタンは出ない。通信を直接送っても、サーバー側で断る
        $this->get('/dashboard')->assertDontSee('整理券を取り消す');
        $this->post('/reservations/cancel', ['game_type' => 'darts'])->assertSessionHasErrors('ticket');
        $this->assertSame(ReservationStatus::Arrived, $lateTicket->fresh()->status);
        // 参加者は「入店させる」を押せない
        $this->post("/staff/reservations/{$lateTicket->id}/enter")->assertForbidden();

        // 退店 → 入店させる
        $this->actingAs($staff);
        $this->post("/staff/reservations/{$quickTicket->id}/checkout")->assertSessionHas('status');
        $this->post("/staff/reservations/{$lateTicket->id}/enter")
            ->assertRedirect(route('staff.index'))
            ->assertSessionHas('status');
        $this->assertSame(ReservationStatus::Entering, $lateTicket->fresh()->status);
    }

    public function test_呼び出されたお客様の画面は赤く呼び出し済みと出る(): void
    {
        $this->actingAs($user = User::factory()->create());
        $service = app(ReservationService::class);
        $service->create($user, GameType::Darts, 1);
        $service->callNext(GameType::Darts);

        // 呼び出し中は、まだ取り消せる
        $this->get('/dashboard')->assertOk()
            ->assertSee('整理券を取り消す')
            ->assertSee('お呼び出し済みです')
            ->assertSee('bg-rose-600', false)
            ->assertSee('data-deadline', false)
            ->assertDontSee('お呼び出し中です');
    }

    public function test_店舗スタッフが不在にできる(): void
    {
        $reservation = app(ReservationService::class)->create(User::factory()->create(), GameType::Darts, 1);
        $this->actingAs(User::factory()->staff()->create());

        $this->post('/staff/call/darts');
        $this->post("/staff/reservations/{$reservation->id}/absent")->assertRedirect(route('staff.index'));

        $this->assertSame(ReservationStatus::Absence, $reservation->fresh()->status);
    }

    public function test_店舗スタッフが呼び出しを保留すると最優先で待ち本人の画面にも出る(): void
    {
        $guest = User::factory()->create();
        $reservation = app(ReservationService::class)->create($guest, GameType::Darts, 1);
        $this->actingAs(User::factory()->staff()->create());

        $this->post('/staff/call/darts');
        $this->get('/staff/board')->assertOk()
            ->assertSee('>保留</button>', false)
            ->assertSee('「退店」を押し忘れると、呼び出されないままになる');

        $this->post("/staff/reservations/{$reservation->id}/hold")
            ->assertRedirect(route('staff.index'))
            ->assertSessionHas('status');
        $this->assertSame(ReservationStatus::Reserved, $reservation->fresh()->status);
        $this->get('/staff/board')->assertOk()->assertSee('保留中・最優先');

        // 2回押しても、エラーになるだけ
        $this->post("/staff/reservations/{$reservation->id}/hold")->assertSessionHasErrors('ticket');

        $this->actingAs($guest);
        $this->get('/dashboard')->assertOk()->assertSee('呼び出しを保留中です');
        // 参加者は保留できない
        $this->post("/staff/reservations/{$reservation->id}/hold")->assertForbidden();
    }

    public function test_スタッフ作成コマンド(): void
    {
        $this->artisan('staff:create')
            ->expectsQuestion('スタッフのニックネーム（ログインID）', 'staff01')
            ->expectsQuestion('パスワード（12文字以上。入力しても画面には表示されません）', 'test-staff-pass-1')
            ->expectsQuestion('パスワード（確認）', 'test-staff-pass-1')
            ->assertSuccessful();

        $this->assertTrue(User::where('nickname', 'staff01')->firstOrFail()->isStaff());

        // 短いパスワードは拒否される
        $this->artisan('staff:create')
            ->expectsQuestion('スタッフのニックネーム（ログインID）', 'staff02')
            ->expectsQuestion('パスワード（12文字以上。入力しても画面には表示されません）', 'short')
            ->expectsQuestion('パスワード（確認）', 'short')
            ->assertFailed();

        $this->assertSame(1, User::count());
    }

    public function test_どの画面にもサイトのアイコンが入っていて画像ファイルもある(): void
    {
        $icons = ['favicon.ico', 'favicon-32x32.png', 'apple-touch-icon.png'];

        // ふつうの画面（共通のレイアウト）と、スキャン専用の画面（レイアウトを使わない）の両方。
        // スキャン専用の画面は、ホーム画面のアイコンからその画面を開く、専用の manifest を使う
        $pages = [
            'site.webmanifest' => fn () => $this->get('/login'),
            'scan.webmanifest' => fn () => $this->actingAs(User::factory()->staff()->create())->get('/staff/scan/full'),
        ];
        foreach ($pages as $manifest => $open) {
            $response = $open()->assertOk();
            foreach ([...$icons, $manifest] as $file) {
                $response->assertSee('href="'.asset($file).'"', false);
            }
        }

        // 書いたファイルが public にあること（manifest の中の画像も）
        $files = [...$icons, ...array_keys($pages)];
        foreach (array_keys($pages) as $manifest) {
            $json = json_decode(file_get_contents(public_path($manifest)), true, flags: JSON_THROW_ON_ERROR);
            $files = array_merge($files, array_map(fn ($icon) => ltrim($icon['src'], '/'), $json['icons']));
        }

        // スキャン専用の manifest は、その画面を全画面で開く
        $scan = json_decode(file_get_contents(public_path('scan.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('/staff/scan/full', $scan['start_url']);
        $this->assertSame('fullscreen', $scan['display']);

        foreach ($files as $file) {
            $this->assertFileExists(public_path($file));
        }
    }
}
