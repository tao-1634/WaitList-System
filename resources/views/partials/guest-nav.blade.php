{{-- 参加者用のメニュー。いま開いているページを濃い色にする。 --}}
@php
    $items = [
        'dashboard' => 'マイページ',
        'ranking' => 'ランキング',
    ];
@endphp

<nav class="mb-5 grid grid-cols-2 gap-2" aria-label="メニュー">
    @foreach ($items as $route => $label)
        <a href="{{ route($route) }}"
            @class([
                'inline-flex min-h-11 items-center justify-center rounded-xl px-4 text-sm font-bold ring-1',
                'bg-indigo-600 text-indigo-950 ring-indigo-600' => request()->routeIs($route),
                'bg-white text-slate-700 ring-slate-300 hover:bg-slate-50' => ! request()->routeIs($route),
            ])
            @if (request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
