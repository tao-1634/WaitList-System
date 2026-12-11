{{--
    ページ送り（{{ $paginator->links() }} が使う見た目）。
    Laravel 標準のものは英語（Showing … results）で出てしまうため、日本語にして置き換えている。
    resources/views/vendor/pagination/ に置くと、標準のものより先に使われる。
--}}
@if ($paginator->hasPages())
    <nav role="navigation" aria-label="ページ送り" class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-600">
            全 <span class="font-bold tabular-nums">{{ $paginator->total() }}</span> 件中
            <span class="font-bold tabular-nums">{{ $paginator->firstItem() }}</span>〜<span class="font-bold tabular-nums">{{ $paginator->lastItem() }}</span> 件
        </p>

        <ul class="flex flex-wrap items-center gap-1">
            {{-- 前へ --}}
            <li>
                @if ($paginator->onFirstPage())
                    <span class="inline-flex min-h-10 items-center rounded-lg px-3 text-sm font-bold text-slate-400 ring-1 ring-slate-200" aria-disabled="true">前へ</span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev"
                        class="inline-flex min-h-10 items-center rounded-lg bg-white px-3 text-sm font-bold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">前へ</a>
                @endif
            </li>

            {{-- ページ番号 --}}
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="inline-flex min-h-10 items-center px-2 text-sm text-slate-500" aria-hidden="true">{{ $element }}</span></li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li>
                            @if ($page == $paginator->currentPage())
                                <span class="inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg bg-indigo-600 px-3 text-sm font-bold tabular-nums text-indigo-950" aria-current="page">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" aria-label="{{ $page }}ページ目へ"
                                    class="inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg bg-white px-3 text-sm font-bold tabular-nums text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach

            {{-- 次へ --}}
            <li>
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next"
                        class="inline-flex min-h-10 items-center rounded-lg bg-white px-3 text-sm font-bold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">次へ</a>
                @else
                    <span class="inline-flex min-h-10 items-center rounded-lg px-3 text-sm font-bold text-slate-400 ring-1 ring-slate-200" aria-disabled="true">次へ</span>
                @endif
            </li>
        </ul>
    </nav>
@endif
