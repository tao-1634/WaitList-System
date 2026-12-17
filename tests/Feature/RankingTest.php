<?php

namespace Tests\Feature;

use App\Enums\DartsGame;
use App\Enums\GameType;
use App\Models\DartScore;
use App\Models\User;
use App\Services\RankingService;
use App\Services\ReservationService;
use App\Services\VisitSummary;
use App\Support\Csv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ダーツのスコア入力・ランキング・集計のテスト。
 */
class RankingTest extends TestCase
{
    use RefreshDatabase;

    private function score(User $user, DartsGame $game, int $darts, int $remaining): DartScore
    {
        $score = new DartScore(['game' => $game, 'darts_thrown' => $darts, 'remaining_points' => $remaining]);
        $score->user()->associate($user);
        $score->save();

        return $score;
    }

    private function staff(): User
    {
        return User::factory()->staff()->create(['nickname' => 'staff01']);
    }

    public function test_pp_dは獲得点数を投げた本数で割った値(): void
    {
        $user = User::factory()->create();

        // 301を21本で上がり → 301 ÷ 21 = 14.3333…
        $finished = $this->score($user, DartsGame::Game301, 21, 0);
        $this->assertSame(301, $finished->points_scored);
        $this->assertSame(14.3333, $finished->ppd);
        $this->assertTrue($finished->finished());

        // 501を24本投げて残り141 → (501 − 141) ÷ 24 = 15
        $unfinished = $this->score($user, DartsGame::Game501, 24, 141);
        $this->assertSame(360, $unfinished->points_scored);
        $this->assertSame(15.0, $unfinished->ppd);
        $this->assertSame(45.0, $unfinished->perRound()); // 1ラウンド平均 = PPD × 3
        $this->assertFalse($unfinished->finished());
    }

    public function test_ランキングは自己ベストで決まり301と501をまとめる(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create()->all();

        $this->score($a, DartsGame::Game301, 30, 0);    // 10.03
        $this->score($a, DartsGame::Game501, 24, 21);   // 20.00 ← Aの自己ベスト
        $this->score($a, DartsGame::Game301, 30, 151);  //  5.00
        $this->score($b, DartsGame::Game301, 21, 0);    // 14.33
        $this->score($c, DartsGame::Game501, 30, 0);    // 16.70

        $ranking = app(RankingService::class)->all();

        $this->assertSame([$a->id, $c->id, $b->id], $ranking->map(fn ($e) => $e['user']->id)->all());
        $this->assertSame([1, 2, 3], $ranking->pluck('rank')->all());
        $this->assertSame(20.0, $ranking[0]['best']->ppd);
        $this->assertSame(DartsGame::Game501, $ranking[0]['best']->game);
        $this->assertSame(3, $ranking[0]['plays']);

        $this->assertSame(3, app(RankingService::class)->entryOf($b)['rank']);
        $this->assertNull(app(RankingService::class)->entryOf(User::factory()->create()));
        $this->assertCount(2, app(RankingService::class)->top(2));
    }

    public function test_同じ_pp_dの人は同じ順位になる(): void
    {
        [$a, $b, $c, $d] = User::factory()->count(4)->create()->all();

        $this->score($a, DartsGame::Game301, 15, 1);   // 20.00
        $this->score($b, DartsGame::Game501, 24, 21);  // 20.00（Aと同じ）
        $this->score($c, DartsGame::Game501, 24, 21);  // 20.00（Aと同じ）
        $this->score($d, DartsGame::Game301, 30, 1);   // 10.00

        $this->assertSame([1, 1, 1, 4], app(RankingService::class)->all()->pluck('rank')->all());
    }

    public function test_スタッフが選んだ人のスコアを記録できる(): void
    {
        $player = User::factory()->create(['nickname' => 'たろう']);
        $staff = $this->staff();

        $this->actingAs($staff)
            ->post('/staff/scores', ['player_id' => $player->id, 'game' => 301, 'rounds' => 7, 'remaining_points' => 0])
            ->assertRedirect(route('staff.scores.index'))
            ->assertSessionHas('status');

        $score = DartScore::firstOrFail();
        $this->assertTrue($score->user->is($player));
        $this->assertTrue($score->recorder->is($staff));
        // 入力はラウンド数。本数は ラウンド数 × 3 で保存し、PPDは本数で割る
        $this->assertSame(21, $score->darts_thrown);
        $this->assertSame(14.3333, $score->ppd);

        $this->get('/staff/scores')->assertOk()->assertSee('たろう')->assertSee('14.33');
    }

    public function test_ラウンド入力にする前の本数の記録は切り上げたラウンド数で直せる(): void
    {
        // 3で割り切れない本数（20本 = 7ラウンド目の途中で上がった）
        $score = $this->score(User::factory()->create(), DartsGame::Game301, 20, 0);
        $this->assertSame(7, $score->rounds());
        $this->actingAs($this->staff());

        $this->get("/staff/scores/{$score->id}/edit")->assertOk()
            ->assertSee('name="rounds"', false)
            ->assertSee('value="7"', false);

        $this->put("/staff/scores/{$score->id}", ['game' => 301, 'rounds' => 8, 'remaining_points' => 0])
            ->assertSessionHasNoErrors();
        $this->assertSame(24, $score->fresh()->darts_thrown);
    }

    public function test_会員証_q_rの中身からプレイした人を調べられる(): void
    {
        $player = User::factory()->create(['nickname' => 'たろう']);
        $staff = $this->staff();
        $this->actingAs($staff);

        $this->postJson('/staff/scores/player', ['code' => $player->qr_token])
            ->assertOk()
            ->assertExactJson(['ok' => true, 'id' => $player->id, 'nickname' => 'たろう']);

        // 関係のないQR、スタッフのQR、ニックネームの文字では見つからない
        $this->postJson('/staff/scores/player', ['code' => 'https://example.com/'])->assertStatus(422)->assertJson(['ok' => false]);
        $this->postJson('/staff/scores/player', ['code' => $staff->qr_token])->assertStatus(422);
        $this->postJson('/staff/scores/player', ['code' => 'たろう'])->assertStatus(422);
    }

    public function test_スコア入力の画面は手入力ではなくボタンと_q_r読み取りで選ぶ(): void
    {
        $playing = User::factory()->create(['nickname' => 'プレイ中の人']);
        $other = User::factory()->create(['nickname' => '関係ない人']);
        $service = app(ReservationService::class);
        $service->create($playing, GameType::Darts, 2);
        $service->callNext(GameType::Darts);
        $service->checkIn($playing->qr_token);

        $this->actingAs($this->staff());
        $this->get('/staff/scores')->assertOk()
            ->assertSee('data-player-id="'.$playing->id.'"', false)
            ->assertDontSee('data-player-id="'.$other->id.'"', false)
            ->assertSee('会員証QRを読み取る')
            ->assertDontSee('name="player"', false)
            ->assertDontSee('<datalist', false);
    }

    public function test_スコア入力に配列を送りつけても画面がエラーにならない(): void
    {
        $player = User::factory()->create(['nickname' => 'たろう']);
        $this->actingAs($this->staff());

        $valid = ['player_id' => $player->id, 'game' => 301, 'rounds' => 7, 'remaining_points' => 0];

        // 数字や文字のはずの項目に、配列（player_id[]=1 のような形）を送る。
        // 入力エラーで元の画面に戻ったとき、その画面が500エラーにならないこと。
        foreach (['player_id', 'game', 'rounds', 'remaining_points'] as $field) {
            $this->from('/staff/scores')
                ->post('/staff/scores', [$field => ['1', '2']] + $valid)
                ->assertRedirect('/staff/scores')
                ->assertSessionHasErrors($field);

            $this->get('/staff/scores')->assertOk();
        }

        // 修正の画面も同じ
        $score = $this->score($player, DartsGame::Game301, 21, 0);
        foreach (['game', 'rounds', 'remaining_points'] as $field) {
            $this->from("/staff/scores/{$score->id}/edit")
                ->put("/staff/scores/{$score->id}", [$field => ['1', '2']] + $valid)
                ->assertSessionHasErrors($field);

            $this->get("/staff/scores/{$score->id}/edit")->assertOk();
        }

        $this->assertSame(1, DartScore::count());
    }

    public function test_直前に同じ人の記録があると保存する前に確認を出す(): void
    {
        $player = User::factory()->create(['nickname' => 'たろう']);
        $this->actingAs($this->staff());
        $input = ['player_id' => $player->id, 'game' => 301, 'rounds' => 7, 'remaining_points' => 0];

        $this->post('/staff/scores', $input)->assertSessionHas('status');
        $first = DartScore::firstOrFail();

        // 3分後に、ほかのスタッフが同じゲームを記録しようとした → 保存せずに、確認を出して戻す
        $this->travel(3)->minutes();
        $this->post('/staff/scores', $input)
            ->assertRedirect(route('staff.scores.index'))
            ->assertSessionHas('duplicate.player_id', $player->id)
            ->assertSessionHasInput('rounds', 7);
        $this->assertSame(1, DartScore::count());

        $this->get('/staff/scores')->assertOk()
            ->assertSee('たろう様は、3分前に記録があります。まだ保存していません。')
            ->assertSee("No.{$first->id}")
            ->assertSee('301・7ラウンド・残り0・PPD 14.33')
            ->assertSee('name="confirm_duplicate_for[]" value="'.$player->id.'"', false)
            ->assertSee('それでも記録する');

        // 別のゲームだったので「それでも記録する」→ 保存される
        $this->post('/staff/scores', $input + ['confirm_duplicate_for' => $player->id])->assertSessionHas('status');
        $this->assertSame(2, DartScore::count());
    }

    public function test_確認は選んだ人が変わったら引き継がない(): void
    {
        $taro = User::factory()->create(['nickname' => 'たろう']);
        $hanako = User::factory()->create(['nickname' => 'はなこ']);
        $this->actingAs($this->staff());
        $score = fn (User $u, array $extra = []) => $this->post('/staff/scores', ['player_id' => $u->id, 'game' => 301, 'rounds' => 7, 'remaining_points' => 0] + $extra);

        $score($taro);
        $score($hanako);

        // たろうさんの確認のIDを付けたまま、はなこさんを記録しようとしても、確認は省かれない
        $score($hanako, ['confirm_duplicate_for' => $taro->id])->assertSessionHas('duplicate.player_id', $hanako->id);
        // 配列などのでたらめな値でも、確認は省かれない
        $score($hanako, ['confirm_duplicate_for' => [$hanako->id]])->assertSessionHas('duplicate.player_id', $hanako->id);
        $this->assertSame(2, DartScore::count());
    }

    public function test_同じ台の何人かをまとめて記録できる(): void
    {
        $taro = User::factory()->create(['nickname' => 'たろう']);
        $hanako = User::factory()->create(['nickname' => 'はなこ']);
        $staff = $this->staff();
        $this->actingAs($staff);

        $this->post('/staff/scores', ['game' => 301, 'players' => [
            ['id' => $taro->id, 'rounds' => 7, 'remaining_points' => 0],
            ['id' => (string) $hanako->id, 'rounds' => '7', 'remaining_points' => '91'],
        ]])
            ->assertRedirect(route('staff.scores.index'))
            ->assertSessionHas('status', 'たろう様（PPD 14.33・現在1位）、はなこ様（PPD 10.00・現在2位）の記録を保存しました（301）。');

        $this->assertSame(2, DartScore::count());
        $t = DartScore::where('user_id', $taro->id)->firstOrFail();
        $h = DartScore::where('user_id', $hanako->id)->firstOrFail();
        // 本数はラウンド数×3。PPDの計算は1人ずつ（1人のときと同じ）
        $this->assertSame([21, 0, 14.3333], [$t->darts_thrown, $t->remaining_points, $t->ppd]);
        $this->assertSame([21, 91, 10.0], [$h->darts_thrown, $h->remaining_points, $h->ppd]);
        $this->assertSame($staff->id, $h->recorded_by);

        // 1人だけでも同じ形で送れる
        $jiro = User::factory()->create(['nickname' => 'じろう']);
        $this->post('/staff/scores', ['game' => 301, 'players' => [['id' => $jiro->id, 'rounds' => 10, 'remaining_points' => 1]]])
            ->assertSessionHas('status');
        $this->assertSame(3, DartScore::count());
    }

    public function test_まとめて記録で1人でも入力ミスがあればだれの分も保存しない(): void
    {
        $taro = User::factory()->create(['nickname' => 'たろう']);
        $hanako = User::factory()->create(['nickname' => 'はなこ']);
        $staff = $this->staff();
        $this->actingAs($staff);
        $ok = ['id' => $taro->id, 'rounds' => 7, 'remaining_points' => 0];

        // はなこさんの分が、2ラウンドで301点（取れない）
        $this->from('/staff/scores')
            ->post('/staff/scores', ['game' => 301, 'players' => [$ok, ['id' => $hanako->id, 'rounds' => 1, 'remaining_points' => 0]]])
            ->assertRedirect('/staff/scores')
            ->assertSessionHasErrors('players.1.rounds');
        $this->assertSame('はなこ様：1ラウンドで301点は取れません（1ラウンドの最大は180点）。ラウンド数と残りの点数を確認してください。', session('errors')->first('players.1.rounds'));
        $this->assertSame(0, DartScore::count());

        // 戻った画面には、選んでいた2人と入れていた数字が残る（JSが行を作るための data-initial）
        $this->get('/staff/scores')->assertOk()
            ->assertSee('はなこ様：1ラウンドで301点', false)
            ->assertSee('"nickname":"\u306f\u306a\u3053"', false);

        $bad = fn (array $players) => $this->post('/staff/scores', ['game' => 301, 'players' => $players]);
        $bad([])->assertSessionHasErrors('players');
        $bad([$ok, $ok])->assertSessionHasErrors('players'); // 同じ人が2回
        $bad([$ok, ['id' => 999999, 'rounds' => 7, 'remaining_points' => 0]])->assertSessionHasErrors('players');
        $bad([$ok, ['id' => $staff->id, 'rounds' => 7, 'remaining_points' => 0]])->assertSessionHasErrors('players'); // スタッフには記録できない
        $bad([$ok, ['id' => [$hanako->id], 'rounds' => 7, 'remaining_points' => 0]])->assertSessionHasErrors('players');
        $bad([$ok, ['id' => '1e3', 'rounds' => 7, 'remaining_points' => 0]])->assertSessionHasErrors('players');
        $bad([$ok, 'x'])->assertSessionHasErrors('players');
        $bad([$ok, ['id' => $hanako->id, 'rounds' => ['7'], 'remaining_points' => 0]])->assertSessionHasErrors('players.1.rounds');
        $bad([$ok, ['id' => $hanako->id, 'rounds' => 7, 'remaining_points' => 302]])->assertSessionHasErrors('players.1.remaining_points');
        $bad([$ok, ['id' => $hanako->id, 'rounds' => 7]])->assertSessionHasErrors('players.1.remaining_points');
        $nine = User::factory()->count(9)->create()->map(fn (User $u) => ['id' => $u->id, 'rounds' => 7, 'remaining_points' => 0])->all();
        $bad($nine)->assertSessionHasErrors('players'); // 9人は多すぎる
        $this->post('/staff/scores', ['game' => 'x', 'players' => [$ok]])->assertSessionHasErrors('game');
        $this->post('/staff/scores', ['game' => 301, 'players' => 'x'])->assertSessionHasErrors('players');

        // でたらめな値で戻ってきても、画面はエラーにならない
        $this->get('/staff/scores')->assertOk();
        $this->assertSame(0, DartScore::count());
    }

    public function test_まとめて記録で直前に記録がある人がいれば確認を出してだれの分も保存しない(): void
    {
        $taro = User::factory()->create(['nickname' => 'たろう']);
        $hanako = User::factory()->create(['nickname' => 'はなこ']);
        $this->actingAs($this->staff());
        $input = ['game' => 301, 'players' => [
            ['id' => $taro->id, 'rounds' => 7, 'remaining_points' => 0],
            ['id' => $hanako->id, 'rounds' => 7, 'remaining_points' => 91],
        ]];

        // はなこさんだけ、さっき記録した
        $this->post('/staff/scores', ['player_id' => $hanako->id, 'game' => 301, 'rounds' => 8, 'remaining_points' => 100])->assertSessionHas('status');
        $this->travel(2)->minutes();

        $this->post('/staff/scores', $input)
            ->assertRedirect(route('staff.scores.index'))
            ->assertSessionHas('duplicates.0.player_id', $hanako->id)
            ->assertSessionMissing('duplicates.1');
        $this->assertSame(1, DartScore::count());

        $this->get('/staff/scores')->assertOk()
            ->assertSee('はなこ様は、2分前に記録があります。まだ保存していません。')
            ->assertSee('name="confirm_duplicate_for[]" value="'.$hanako->id.'"', false)
            ->assertDontSee('たろう様は、');

        // 確認した人と違う人のIDでは省かれない
        $this->post('/staff/scores', $input + ['confirm_duplicate_for' => [$taro->id]])->assertSessionHas('duplicates');
        $this->assertSame(1, DartScore::count());

        // 「それでも記録する」→ 2人とも保存される
        $this->post('/staff/scores', $input + ['confirm_duplicate_for' => [(string) $hanako->id]])->assertSessionHas('status');
        $this->assertSame(3, DartScore::count());

        // 1人ずつの画面の確認（スカラーで送られてくる）でも通る
        $this->post('/staff/scores', $input)->assertSessionHas('duplicates');
        $this->post('/staff/scores', $input + ['confirm_duplicate_for' => [$taro->id, $hanako->id]])->assertSessionHas('status');
        $this->assertSame(5, DartScore::count());
    }

    public function test_更新前の1人ずつの画面から送られてきた入力エラーも新しい画面に残る(): void
    {
        $taro = User::factory()->create(['nickname' => 'たろう']);
        $this->actingAs($this->staff());

        $this->from('/staff/scores')
            ->post('/staff/scores', ['player_id' => $taro->id, 'game' => 301, 'rounds' => 1, 'remaining_points' => 0])
            ->assertSessionHasErrors('rounds');

        $this->get('/staff/scores')->assertOk()
            ->assertSee('"id":'.$taro->id.',"nickname":"\u305f\u308d\u3046","rounds":"1","remaining_points":"0"', false);
    }

    public function test_時間がたっていれば確認は出ない(): void
    {
        $player = User::factory()->create();
        $this->actingAs($this->staff());
        $input = ['player_id' => $player->id, 'game' => 301, 'rounds' => 10, 'remaining_points' => 0];

        $this->post('/staff/scores', $input)->assertSessionHas('status');
        $this->travel(6)->minutes();
        $this->post('/staff/scores', $input)->assertSessionHas('status')->assertSessionMissing('duplicate');
        $this->assertSame(2, DartScore::count());

        // 設定を 0 にすると、確認しない
        config(['ticket.score_duplicate_minutes' => 0]);
        $this->post('/staff/scores', $input)->assertSessionHas('status');
        $this->assertSame(3, DartScore::count());
    }

    public function test_候補のボタンに今回の来店で記録した回数と時刻が出る(): void
    {
        $this->travelTo('2026-12-18 13:00:00');
        $service = app(ReservationService::class);
        $player = User::factory()->create(['nickname' => 'たろう']);

        // 前回の来店の記録（数えない）
        $this->score($player, DartsGame::Game301, 21, 0);
        $this->travel(1)->hours();

        $service->create($player, GameType::Darts, 1);
        $service->callNext(GameType::Darts);
        $service->checkIn($player->qr_token);

        $this->actingAs($this->staff());
        $this->get('/staff/scores')->assertOk()->assertDontSee('記録1回');

        $this->travel(10)->minutes();
        $this->post('/staff/scores', ['player_id' => $player->id, 'game' => 301, 'rounds' => 7, 'remaining_points' => 0]);

        // 直前（5分以内）の記録は、黄色で目立たせる
        $this->get('/staff/scores')->assertOk()
            ->assertSee('記録1回・最後 14:10')
            ->assertSee('bg-amber-400', false);

        // 時間がたつと、黄色ではなくなる
        $this->travel(6)->minutes();
        $this->get('/staff/scores')->assertOk()
            ->assertSee('記録1回・最後 14:10')
            ->assertDontSee('bg-amber-400 font-bold', false);
    }

    public function test_スコアの入力チェック(): void
    {
        $player = User::factory()->create(['nickname' => 'たろう']);
        $this->actingAs($staff = $this->staff());

        $valid = ['player_id' => $player->id, 'game' => 301, 'rounds' => 7, 'remaining_points' => 0];

        // いない人
        $this->post('/staff/scores', ['player_id' => 999999] + $valid)->assertSessionHasErrors('player_id');
        // だれも選んでいない
        $this->post('/staff/scores', ['player_id' => ''] + $valid)->assertSessionHasErrors('player_id');
        // ニックネームの手入力は受け付けない
        $this->post('/staff/scores', ['player' => 'たろう'] + array_diff_key($valid, ['player_id' => 0]))->assertSessionHasErrors('player_id');
        // スタッフのアカウントには記録できない
        $this->post('/staff/scores', ['player_id' => $staff->id] + $valid)->assertSessionHasErrors('player_id');
        // 301・501以外
        $this->post('/staff/scores', ['game' => 701] + $valid)->assertSessionHasErrors('game');
        // 2026年度は301だけ。501は選べない
        $this->post('/staff/scores', ['game' => 501] + $valid)->assertSessionHasErrors('game');
        // ラウンド数が0
        $this->post('/staff/scores', ['rounds' => 0] + $valid)->assertSessionHasErrors('rounds');
        // 残りがスタートの点数より多い
        $this->post('/staff/scores', ['remaining_points' => 302] + $valid)->assertSessionHasErrors('remaining_points');
        // 残りがマイナス
        $this->post('/staff/scores', ['remaining_points' => -1] + $valid)->assertSessionHasErrors('remaining_points');
        // 1ラウンドで301点は取れない（1ラウンドの最大は180点）
        $this->post('/staff/scores', ['rounds' => 1] + $valid)->assertSessionHasErrors('rounds');

        $this->assertSame(0, DartScore::count());

        // 2ラウンド（6本）で301点は、理論上ありえるので通る
        $this->post('/staff/scores', ['rounds' => 2] + $valid)->assertSessionHasNoErrors();
        $this->assertSame(1, DartScore::count());
    }

    public function test_スコアの修正と削除(): void
    {
        config(['ticket.darts_games' => ['301', '501']]);
        $score = $this->score(User::factory()->create(), DartsGame::Game301, 21, 0);
        $this->actingAs($this->staff());

        $this->get("/staff/scores/{$score->id}/edit")->assertOk();

        $this->put("/staff/scores/{$score->id}", ['game' => 501, 'rounds' => 10, 'remaining_points' => 51])
            ->assertRedirect(route('staff.scores.index'));

        $score->refresh();
        $this->assertSame(DartsGame::Game501, $score->game);
        $this->assertSame(450, $score->points_scored); // 修正すると、獲得点数とPPDも計算し直される
        $this->assertSame(15.0, $score->ppd);

        $this->delete("/staff/scores/{$score->id}")->assertRedirect(route('staff.scores.index'));
        $this->assertSame(0, DartScore::count());
    }

    public function test_参加者はスコア入力と集計を開けず操作もできない(): void
    {
        $guest = User::factory()->create(['nickname' => 'たろう']);
        $score = $this->score($guest, DartsGame::Game301, 30, 0);

        $this->actingAs($guest);
        $this->get('/staff/scores')->assertForbidden();
        $this->get('/staff/summary')->assertForbidden();
        $this->get('/staff/summary/ranking.csv')->assertForbidden();
        $this->get('/staff/summary/scores.csv')->assertForbidden();
        $this->get("/staff/scores/{$score->id}/edit")->assertForbidden();

        // 自分で良いスコアを入れたり、書き換えたり、消したりはできない
        $this->post('/staff/scores', ['player_id' => $score->user_id, 'game' => 301, 'rounds' => 2, 'remaining_points' => 0])->assertForbidden();
        $this->postJson('/staff/scores/player', ['code' => 'x'])->assertForbidden();
        $this->put("/staff/scores/{$score->id}", ['game' => 301, 'rounds' => 2, 'remaining_points' => 0])->assertForbidden();
        $this->delete("/staff/scores/{$score->id}")->assertForbidden();

        $this->assertSame(1, DartScore::count());
        $this->assertSame(10.0333, $score->fresh()->ppd);
    }

    public function test_ランキングのページに上位と自分の順位が出る(): void
    {
        $me = User::factory()->create(['nickname' => 'わたし']);
        $rival = User::factory()->create(['nickname' => 'ライバル']);

        $this->actingAs($me);
        $this->get('/ranking')->assertOk()->assertSee('まだ誰の記録もありません');

        $this->score($rival, DartsGame::Game501, 24, 21); // 20.00
        $this->get('/ranking')->assertOk()->assertSee('ライバル')->assertSee('20.00')->assertSee('まだ記録がありません');

        $this->score($me, DartsGame::Game301, 21, 0); // 14.33
        $this->get('/ranking')->assertOk()
            ->assertSee('あなたの成績')
            ->assertSee('14.33')
            ->assertSeeInOrder(['ライバル', 'わたし']);
    }

    public function test_ランキングのページは上位10人まで(): void
    {
        $users = User::factory()->count(12)->create();
        foreach ($users as $i => $user) {
            // 1人目がいちばん高く、12人目がいちばん低い
            $this->score($user, DartsGame::Game301, 20 + $i, 0);
        }

        $this->actingAs($users[11]);
        $response = $this->get('/ranking')->assertOk();

        $response->assertSee($users[9]->nickname);       // 10位は出る
        $response->assertDontSee($users[10]->nickname);  // 11位は出ない
        $response->assertSee('12');                      // 自分（12位）の順位は出る
    }

    public function test_ランキングはマイページとは別のページにある(): void
    {
        $me = User::factory()->create(['nickname' => 'わたし']);
        $this->score($me, DartsGame::Game301, 21, 0);

        $this->get('/ranking')->assertRedirect(route('login'));

        $this->actingAs($me);
        // マイページには自分の順位だけを出し、上位の一覧はランキングのページで見る
        $this->get('/dashboard')->assertOk()
            ->assertSee(route('ranking'))
            ->assertSee('ダーツの順位')
            ->assertDontSee('TOP PLAYERS');

        // スタッフは参加者むけのページではなく、集計ページで見る
        $this->actingAs($this->staff());
        $this->get('/ranking')->assertRedirect(route('staff.index'));
    }

    public function test_ランキングを見ているときに呼ばれたらお知らせが出る(): void
    {
        $me = User::factory()->create();
        app(ReservationService::class)->create($me, GameType::Darts, 1);

        $this->actingAs($me);
        $this->get('/ranking')->assertOk()->assertDontSee('お呼び出し済みです');

        app(ReservationService::class)->callNext(GameType::Darts);
        $this->get('/ranking')->assertOk()->assertSee('お呼び出し済みです');
    }

    public function test_集計ページに全員のランキングと来店の集計が出る(): void
    {
        $this->travelTo('2026-12-18 10:00:00');

        $service = app(ReservationService::class);
        $users = User::factory()->count(12)->create();
        foreach ($users as $i => $user) {
            $this->score($user, DartsGame::Game301, 20 + $i, 0);
        }

        // ダーツ: 3組発行 → 1組は入店、1組はキャンセル、1組は順番待ちのまま
        $entered = $service->create($users[0], GameType::Darts, 3);
        $cancelled = $service->create($users[1], GameType::Darts, 2);
        $service->create($users[2], GameType::Darts, 1);
        $service->cancel($cancelled->user, $cancelled->game_type);

        $this->travel(12)->minutes();
        $service->callNext(GameType::Darts);
        $service->checkIn($entered->user->qr_token);

        $rows = app(VisitSummary::class)->rows();
        $this->assertCount(1, $rows);
        $this->assertSame('2026-12-18', $rows[0]['date']);
        $this->assertSame(GameType::Darts, $rows[0]['game']);
        $this->assertSame(3, $rows[0]['issued']);
        $this->assertSame(1, $rows[0]['entered_groups']);
        $this->assertSame(3, $rows[0]['entered_people']);
        $this->assertSame(1, $rows[0]['cancelled']);
        $this->assertSame(0, $rows[0]['absent']);
        $this->assertSame(12.0, $rows[0]['average_wait_minutes']);

        $this->actingAs($this->staff());
        $this->get('/staff/summary')->assertOk()
            ->assertSee($users[9]->nickname)       // 集計ページは上位10人まで
            ->assertDontSee($users[10]->nickname)  // 11位以下は、ランキング一覧のページで見る
            ->assertSee(route('staff.ranking'))
            ->assertSee('12.0分');
    }

    public function test_マイページに自分の順位と参加人数と1つ上までの差が出る(): void
    {
        [$a, $b, $me, $d] = User::factory()->count(4)->create()->all();
        $this->score($a, DartsGame::Game301, 15, 1);   // 20.00 → 1位
        $this->score($b, DartsGame::Game301, 15, 1);   // 20.00 → 1位
        $this->score($me, DartsGame::Game301, 21, 0);  // 14.33 → 3位
        $this->score($me, DartsGame::Game301, 30, 1);  // 10.00（自己ベストではない）
        $this->score($d, DartsGame::Game301, 30, 1);   // 10.00 → 4位

        $standing = app(RankingService::class)->standingOf($me);
        $this->assertSame(3, $standing['entry']['rank']);
        $this->assertSame(4, $standing['total']);
        $this->assertSame(1, $standing['above']['rank']);
        $this->assertSame(2, $standing['entry']['plays']);

        $this->actingAs($me);
        $this->get('/dashboard')->assertOk()
            ->assertSeeInOrder(['ダーツの順位', '3', '位', '参加 4人中', '14.33', '301点 ÷ 21本・プレイ2回'])
            ->assertSee('1位まで、あと PPD')
            ->assertSee('5.67'); // 20.00 − 14.3333 = 5.6667 → 切り上げて 5.67

        // 1位の人には「いま1位です」
        $this->actingAs($a);
        $this->get('/dashboard')->assertOk()->assertSee('いま1位です');
    }

    public function test_マイページで1回ごとの点数を見られる(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $this->score($me, DartsGame::Game301, 30, 1);   // 1回目 10.00
        $this->score($other, DartsGame::Game301, 9, 0); // ほかの人の記録は出さない
        $this->score($me, DartsGame::Game301, 21, 0);   // 2回目 14.33 ← 自己ベスト
        $this->score($me, DartsGame::Game301, 24, 61);  // 3回目 10.00

        $this->actingAs($me);
        $this->get('/dashboard')->assertOk()
            ->assertSee('1回ごとの記録（3回）')
            ->assertSeeInOrder([
                '1回目', '300点 ÷ 30本', '残り1点', '10.00',
                '2回目', '301点 ÷ 21本', '上がり', '今日のベスト', '14.33', // ランキングは日ごとなので「今日のベスト」
                '3回目', '240点 ÷ 24本', '残り61点', '10.00',
            ])
            ->assertDontSee('4回目')
            ->assertDontSee('33.44');
    }

    public function test_マイページは記録がなければ順位のかわりに案内を出す(): void
    {
        $me = User::factory()->create();
        $this->assertNull(app(RankingService::class)->standingOf($me));

        $this->actingAs($me);
        $this->get('/dashboard')->assertOk()
            ->assertSee('ダーツの順位')
            ->assertSee('まだ記録がありません');
    }

    public function test_ダーツを出店しないときは記録のない人に順位のカードを出さない(): void
    {
        config(['ticket.games' => ['minigame']]);
        $me = User::factory()->create();

        $this->actingAs($me);
        $this->get('/dashboard')->assertOk()->assertDontSee('ダーツの順位');
    }

    public function test_スタッフのランキング一覧には全員が出てニックネームで絞り込める(): void
    {
        $users = User::factory()->count(12)->sequence(fn ($seq) => ['nickname' => 'player'.($seq->index + 1)])->create();
        foreach ($users as $i => $user) {
            $this->score($user, DartsGame::Game301, 20 + $i, 0);
        }

        // 参加者は見られない
        $this->actingAs($users[0]);
        $this->get('/staff/ranking')->assertForbidden();

        $this->actingAs($this->staff());
        $this->get('/staff/ranking')->assertOk()
            ->assertSee('参加 12人')
            ->assertSeeInOrder(['player1', 'player2', 'player11', 'player12']);

        // 全角で打っても見つかる。順位は全員の中での順位のまま
        $this->get('/staff/ranking?q='.urlencode('ＰＬＡＹＥＲ12'))->assertOk()
            ->assertSee('player12')
            ->assertDontSee('player11')
            ->assertSee('<td class="py-2 pr-3 text-lg font-black tabular-nums">12</td>', false);

        $this->get('/staff/ranking?q=nobody')->assertOk()->assertSee('ランキングにいません');

        // 長すぎる検索語はエラー
        $this->get('/staff/ranking?q='.str_repeat('a', 51))->assertSessionHasErrors('q');
    }

    public function test_cs_vをダウンロードできる(): void
    {
        $user = User::factory()->create(['nickname' => 'たろう']);
        $this->score($user, DartsGame::Game301, 21, 0);
        $this->actingAs($this->staff());

        $ranking = $this->get('/staff/summary/ranking.csv')->assertOk()->assertDownload();
        $csv = $ranking->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv); // Excelで文字化けしないための目印（BOM）
        $this->assertStringContainsString('順位,ニックネーム,PPD', $csv);
        $this->assertStringContainsString('1,たろう,14.33,43.00,301,301,21,1,', $csv);

        $scores = $this->get('/staff/summary/scores.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('たろう,301,21,0,301,14.33', $csv = $scores);
    }

    public function test_cs_vでは数式として実行されそうな文字列を無害化する(): void
    {
        $this->assertSame("'=1+1", Csv::safe('=1+1'));
        $this->assertSame("'-taro", Csv::safe('-taro'));
        $this->assertSame("'+81", Csv::safe('+81'));
        $this->assertSame("'@cmd", Csv::safe('@cmd'));
        $this->assertSame('taro', Csv::safe('taro'));
        $this->assertSame(-5, Csv::safe(-5)); // 数値はそのまま

        // ニックネームが - で始まる人がいても、CSVでは ' が付く
        $user = User::factory()->create(['nickname' => '-taro']);
        $this->score($user, DartsGame::Game301, 21, 0);

        $csv = $this->actingAs($this->staff())->get('/staff/summary/ranking.csv')->streamedContent();
        $this->assertStringContainsString("1,'-taro,", $csv);
    }

    public function test_ダーツは301だけで501の過去の記録は501のまま直せる(): void
    {
        $this->actingAs($this->staff());

        // 入力画面のゲームは301だけ
        $this->get('/staff/scores')->assertOk()
            ->assertSee('name="game" value="301"', false)
            ->assertDontSee('name="game" value="501"', false);

        // 501で記録した過去の記録は、直す画面で501も選べる
        $old = $this->score(User::factory()->create(), DartsGame::Game501, 30, 51);
        $this->get("/staff/scores/{$old->id}/edit")->assertOk()
            ->assertSee('name="game" value="501"', false);
        $this->put("/staff/scores/{$old->id}", ['game' => 501, 'rounds' => 8, 'remaining_points' => 21])
            ->assertRedirect(route('staff.scores.index'));
        $this->assertSame(DartsGame::Game501, $old->fresh()->game);

        // 301の記録を501に変えることはできない
        $new = $this->score(User::factory()->create(), DartsGame::Game301, 21, 0);
        $this->put("/staff/scores/{$new->id}", ['game' => 501, 'rounds' => 10, 'remaining_points' => 51])
            ->assertSessionHasErrors('game');

        $this->get('/staff/summary')->assertOk()->assertSee('301のゲームで');
    }

    public function test_プロジェクター用のランキング画面と更新用の_json(): void
    {
        $users = User::factory()->count(12)->sequence(fn ($seq) => ['nickname' => 'player'.($seq->index + 1)])->create();
        foreach ($users as $i => $user) {
            $this->score($user, DartsGame::Game301, 20 + $i, 0);
        }
        $users[0]->update(['nickname' => '<b>bold</b>']);

        // 参加者・ログインしていない人は見られない
        $this->actingAs($users[1]);
        $this->get('/staff/ranking/screen')->assertForbidden();
        $this->getJson('/staff/ranking/screen/data')->assertForbidden();
        auth()->logout();
        $this->getJson('/staff/ranking/screen/data')->assertUnauthorized();

        $this->actingAs($this->staff());
        $this->get('/staff/ranking/screen')->assertOk()
            ->assertSee('&lt;b&gt;bold&lt;/b&gt;', false)  // ニックネームはエスケープして出す
            ->assertSee('player10')
            ->assertDontSee('player11')                    // 上位10人まで
            ->assertSee('整理券はこちら')
            ->assertSee('<svg', false)
            ->assertSee(route('staff.ranking.screen-data'));

        $json = $this->getJson('/staff/ranking/screen/data')->assertOk()
            ->assertJsonCount(10, 'entries')
            ->assertJsonPath('total', 12)
            ->assertJsonPath('entries.0.nickname', '<b>bold</b>')
            ->assertJsonPath('entries.0.ppd', '15.05')
            ->assertJsonPath('entries.9.rank', 10)
            ->json();
        // 出すのは順位・ニックネーム・PPD・プレイ回数だけ
        $this->assertSame(['id', 'rank', 'nickname', 'ppd', 'plays'], array_keys($json['entries'][0]));

        $this->get('/staff/ranking')->assertSee(route('staff.ranking.screen'));
    }
}
