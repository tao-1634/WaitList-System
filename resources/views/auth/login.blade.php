@extends('layouts.app')

@section('title', 'ログイン')

@section('content')
    <div class="mx-auto max-w-md">
        <h1 class="mb-5 text-2xl font-bold">ログイン</h1>

        @if (str_contains((string) session('url.intended'), '/join/'))
            {{-- 同行者用QRコードを読んで来た人への案内 --}}
            <p class="mb-4 rounded-xl bg-indigo-50 px-4 py-3 text-sm font-bold text-indigo-900 ring-1 ring-indigo-200">
                ログインすると、同行者として参加する画面に戻ります。
            </p>
        @endif

        <form method="POST" action="{{ route('login') }}" class="card space-y-5">
            @csrf

            <div>
                <label for="nickname" class="field-label">ニックネーム</label>
                <input id="nickname" name="nickname" type="text" value="{{ is_string(old('nickname')) ? old('nickname') : '' }}" maxlength="20"
                    autocomplete="username" required autofocus class="field-input">
            </div>

            <div>
                <label for="password" class="field-label">パスワード</label>
                <input id="password" name="password" type="password"
                    autocomplete="current-password" required class="field-input">
            </div>

            <button type="submit" class="btn btn-primary w-full">ログイン</button>
        </form>

        <p class="mt-5 text-center text-sm">
            はじめての方は <a href="{{ route('register') }}" class="font-bold text-indigo-700 underline">アカウント作成</a>
        </p>
    </div>
@endsection
