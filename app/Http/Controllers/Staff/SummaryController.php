<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\DartScore;
use App\Services\RankingService;
use App\Services\VisitSummary;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 集計ページ（スタッフ専用）。全員のランキング、来店の集計、CSVダウンロード。
 */
class SummaryController extends Controller
{
    public function index(RankingService $ranking, VisitSummary $visits): View
    {
        // ランキングは今日のぶん（日ごとに集計するとき。ほかの日は「ランキング」のページで見る）
        $all = $ranking->all();

        return view('staff.summary', [
            'ranking' => $all,
            'rankingDay' => $ranking->day(),
            'visits' => $visits->rows(),
            'scoreCount' => $ranking->isDaily() ? $all->sum('plays') : DartScore::count(),
        ]);
    }

    public function rankingCsv(Request $request, RankingService $ranking): StreamedResponse
    {
        // 日ごとに集計するときの、どの日のランキングか（例：?day=2026-12-18）。無ければ今日
        $validated = $request->validate(['day' => ['nullable', 'date_format:Y-m-d']]);
        $day = $ranking->day(isset($validated['day']) ? CarbonImmutable::parse($validated['day'], config('app.timezone')) : null);

        $rows = $ranking->all($day)->map(fn (array $entry) => [
            $entry['rank'],
            $entry['user']->nickname,
            number_format($entry['best']->ppd, 2, '.', ''),
            number_format($entry['best']->perRound(), 2, '.', ''),
            $entry['best']->game->label(),
            $entry['best']->points_scored,
            $entry['best']->darts_thrown,
            $entry['plays'],
            $entry['best']->created_at->format('Y-m-d H:i'),
        ]);

        return Csv::download(
            'darts-ranking-'.($day ? $day->format('Ymd').'-' : '').now()->format('Ymd-His').'.csv',
            ['順位', 'ニックネーム', 'PPD', '1ラウンド平均', 'ゲーム', '獲得点数', '投げた本数', 'プレイ回数', '記録日時'],
            $rows,
        );
    }

    public function scoresCsv(): StreamedResponse
    {
        $rows = DartScore::query()
            ->with(['user:id,nickname', 'recorder:id,nickname'])
            ->orderBy('id')
            ->get()
            ->map(fn (DartScore $score) => [
                $score->id,
                $score->created_at->format('Y-m-d H:i'),
                $score->user->nickname,
                $score->game->label(),
                $score->darts_thrown,
                $score->remaining_points,
                $score->points_scored,
                number_format($score->ppd, 2, '.', ''),
                $score->recorder?->nickname,
            ]);

        return Csv::download(
            'darts-scores-'.now()->format('Ymd-His').'.csv',
            ['No.', '記録日時', 'ニックネーム', 'ゲーム', '投げた本数', '残りの点数', '獲得点数', 'PPD', '入力したスタッフ'],
            $rows,
        );
    }
}
