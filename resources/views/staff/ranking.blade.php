@extends('layouts.app')

@section('title', 'ランキング一覧')

@section('content')
    @include('staff._nav')

    @include('staff._heading', [
        'eyebrow' => 'RANKING',
        'title' => 'ダーツ ランキング（全員）',
        'description' => \App\Enums\DartsGame::rankingNote().'、1人につき自己ベストのPPDで順位を決めます。参加 '.$total.'人・記録 '.$scoreCount.'件。',
    ])

    <section class="card">
        {{-- ニックネームで絞り込む。GETなので、絞り込んだ状態のURLをそのまま開き直せる --}}
        <form method="GET" action="{{ route('staff.ranking') }}" class="flex flex-wrap items-end gap-2" role="search">
            <div class="min-w-0 flex-1">
                <label for="ranking-q" class="field-label">ニックネームで探す</label>
                <input id="ranking-q" name="q" type="search" value="{{ $query }}" maxlength="50" autocomplete="off"
                    class="field-input" placeholder="ニックネームの一部">
            </div>
            <button type="submit" class="btn btn-primary">探す</button>
            @if ($query !== '')
                <a href="{{ route('staff.ranking') }}" class="btn btn-quiet">全員を表示</a>
            @endif
            <a href="{{ route('staff.summary.ranking-csv') }}" class="btn btn-quiet">CSVで保存</a>
            <a href="{{ route('staff.ranking.screen') }}" class="btn btn-quiet" target="_blank" rel="noopener">プロジェクター用の画面を開く</a>
        </form>

        @if ($total === 0)
            <p class="mt-4 text-sm text-slate-500">まだ記録がありません。</p>
        @elseif ($entries->isEmpty())
            <p class="mt-4 text-sm text-slate-500">「{{ $query }}」を含むニックネームの人は、ランキングにいません。</p>
        @else
            @if ($query !== '')
                <p class="mt-4 text-sm text-slate-600">「{{ $query }}」を含む人：{{ $entries->count() }}人（順位は全員の中での順位です）</p>
            @endif
            @include('staff._ranking-table', ['entries' => $entries])
        @endif
    </section>
@endsection
