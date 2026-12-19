<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\DartScore;
use App\Services\MemberQr;
use App\Services\RankingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * ダーツのランキングを全員ぶん一覧にするページ（スタッフ専用）。
 *
 * 集計ページには上位だけを出し、全員はこのページで見る。
 * ニックネームで絞り込める（順位は全員の中での順位のまま出す）。
 */
class RankingController extends Controller
{
    public function index(Request $request, RankingService $ranking): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:50'],
            // 日ごとに集計するときの、見る日（例：2026-12-18）。無ければ今日
            'day' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $query = trim((string) ($validated['q'] ?? ''));
        $day = $ranking->day(isset($validated['day']) ? CarbonImmutable::parse($validated['day'], config('app.timezone')) : null);

        $all = $ranking->all($day);

        // 絞り込み。大文字・小文字、全角・半角のちがいは区別しない（例：「ＡＢＣ」でも「abc」が見つかる）
        $needle = $this->normalize($query);
        $entries = $needle === ''
            ? $all
            : $all->filter(fn (array $entry) => Str::contains($this->normalize($entry['user']->nickname), $needle))->values();

        return view('staff.ranking', [
            'entries' => $entries,
            'total' => $all->count(),
            // その日の記録の件数（日ごとにしない設定なら全部）
            'scoreCount' => $day ? $all->sum('plays') : DartScore::count(),
            'query' => $query,
            'day' => $day,
            // 日を切り替えるボタン（記録がある日と今日）
            'days' => $day ? collect($ranking->recordedDays())->push($ranking->day())
                ->unique(fn (CarbonImmutable $d) => $d->format('Y-m-d'))->sortBy(fn (CarbonImmutable $d) => $d->timestamp)->values() : collect(),
        ]);
    }

    /**
     * 教室のプロジェクターに映す、ランキングの画面。
     * スタッフのパソコンで開いておけば、あとは数秒おきに自動で新しい順位に変わる（操作いらず）。
     * 映すのはニックネームとPPDなど、ランキングのページに出しているものだけ。
     * 右側に、整理券のサイトのQRコードを出す（見た人がその場で整理券を取れるように）。
     */
    public function screen(Request $request, RankingService $ranking, MemberQr $qr): View
    {
        $siteUrl = route('home');

        return view('staff.ranking-screen', [
            'data' => $this->screenPayload($ranking),
            'siteUrl' => $siteUrl,
            'siteQrSvg' => $qr->forText($siteUrl),
            'interval' => self::SCREEN_REFRESH_SECONDS,
        ]);
    }

    /** プロジェクターの画面が数秒おきに取りに来る、最新のランキング（JSON） */
    public function screenData(RankingService $ranking): JsonResponse
    {
        return response()->json($this->screenPayload($ranking));
    }

    /** プロジェクターの画面に出す人数 */
    public const SCREEN_LIMIT = 10;

    /** プロジェクターの画面を更新する間隔（秒） */
    public const SCREEN_REFRESH_SECONDS = 15;

    /**
     * プロジェクターの画面に出す中身。
     * id は「同じ人か」を見分けるためだけに使う（順位が上がった人を光らせる）。
     *
     * @return array{entries: list<array{id: int, rank: int, nickname: string, ppd: string, plays: int}>, total: int, updated_at: string}
     */
    private function screenPayload(RankingService $ranking): array
    {
        $all = $ranking->all();

        return [
            'entries' => $all->take(self::SCREEN_LIMIT)->map(fn (array $entry) => [
                'id' => $entry['user']->id,
                'rank' => $entry['rank'],
                'nickname' => $entry['user']->nickname,
                'ppd' => number_format($entry['best']->ppd, 2),
                'plays' => $entry['plays'],
            ])->values()->all(),
            'total' => $all->count(),
            'updated_at' => now()->format('H:i'),
        ];
    }

    /** 比べるための形にそろえる（全角英数字→半角、カタカナ・ひらがなはそのまま、小文字に） */
    private function normalize(string $text): string
    {
        return mb_strtolower(mb_convert_kana($text, 'as', 'UTF-8'), 'UTF-8');
    }
}
