{{-- スタッフ用のメニュー。いま開いているページを濃い色にする。 --}}
@php
    $items = [
        'staff.index' => '店舗画面',
        'staff.scan' => '入店照合',
        'staff.scores.index' => 'スコア入力',
        'staff.ranking' => 'ランキング',
        'staff.summary' => '集計',
    ];
@endphp

<nav class="mb-5 flex flex-wrap gap-2" aria-label="スタッフメニュー">
    @foreach ($items as $route => $label)
        <a href="{{ route($route) }}"
            @class([
                'inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-bold ring-1',
                'bg-indigo-600 text-indigo-950 ring-indigo-600' => request()->routeIs($route),
                'bg-white text-slate-700 ring-slate-300 hover:bg-slate-50' => ! request()->routeIs($route),
            ])
            @if (request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
