<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\DartScore;
use App\Services\RankingService;
use App\Services\VisitSummary;
use App\Support\Csv;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 集計ページ（スタッフ専用）。全員のランキング、来店の集計、CSVダウンロード。
 */
class SummaryController extends Controller
{
    public function index(RankingService $ranking, VisitSummary $visits): View
    {
        return view('staff.summary', [
            'ranking' => $ranking->all(),
            'visits' => $visits->rows(),
            'scoreCount' => DartScore::count(),
        ]);
    }

    public function rankingCsv(RankingService $ranking): StreamedResponse
    {
        $rows = $ranking->all()->map(fn (array $entry) => [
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
            'darts-ranking-'.now()->format('Ymd-His').'.csv',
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
