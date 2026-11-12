<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- JavaScriptからPOSTするときに使う、CSRF対策のトークン --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- サーバーの現在時刻（ミリ秒）。カウントダウンのずれ補正に使う --}}
    <meta name="server-now" content="{{ now()->getTimestampMs() }}">
    <title>@yield('title', '整理券') | ダーツ＆ビリヤード</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 antialiased">
    <header class="bg-indigo-700 text-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-3 px-4 py-3">
            <a href="{{ route('home') }}" class="text-base font-bold whitespace-nowrap">ダーツ＆ビリヤード</a>

            @auth
                <div class="flex min-w-0 items-center gap-3 text-sm">
                    <span class="max-w-32 truncate">{{ auth()->user()->nickname }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-lg px-3 py-2 whitespace-nowrap ring-1 ring-white/50 hover:bg-white/10">ログアウト</button>
                    </form>
                </div>
            @endauth
        </div>
    </header>

    <main class="mx-auto max-w-5xl px-4 py-6">
        @if (session('status'))
            <p role="status" class="mb-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-800 ring-1 ring-emerald-200">
                {{ session('status') }}
            </p>
        @endif

        @if ($errors->any())
            <div role="alert" class="mb-4 rounded-xl bg-rose-50 px-4 py-3 text-sm font-bold text-rose-800 ring-1 ring-rose-200">
                <ul class="space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
