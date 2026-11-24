@extends('layouts.app')

@section('title', 'アカウント作成')

@section('content')
    <div class="mx-auto max-w-md">
        <h1 class="mb-1 text-2xl font-bold">アカウント作成</h1>
        <p class="mb-5 text-sm text-slate-600">
            整理券の受け取りと、ダーツのランキングへの参加に使います。同じ組の方も、ランキングに載るには1人ずつ作成してください。
        </p>

        @if (str_contains((string) session('url.intended'), '/join/'))
            {{-- 同行者用QRコードを読んで来た人への案内 --}}
            <p class="mb-4 rounded-xl bg-indigo-50 px-4 py-3 text-sm font-bold text-indigo-900 ring-1 ring-indigo-200">
                アカウントを作成すると、同行者として参加する画面に戻ります。
            </p>
        @endif

        <form method="POST" action="{{ route('register') }}" class="card space-y-5">
            @csrf

            <div>
                <label for="nickname" class="field-label">ニックネーム</label>
                <input id="nickname" name="nickname" type="text" value="{{ is_string(old('nickname')) ? old('nickname') : '' }}" maxlength="20"
                    autocomplete="username" required class="field-input">
                <p class="mt-1 text-xs text-slate-500">20文字まで。お店での呼び出しと、ランキングに表示されます。本名は入れないでください。</p>
            </div>

            <div>
                <label for="password" class="field-label">パスワード</label>
                <input id="password" name="password" type="password" minlength="8"
                    autocomplete="new-password" required class="field-input">
                <p class="mt-1 text-xs text-slate-500">8文字以上。忘れると再発行できないので、メモしておいてください。</p>
            </div>

            <div>
                <label for="password_confirmation" class="field-label">パスワード（もう一度）</label>
                <input id="password_confirmation" name="password_confirmation" type="password" minlength="8"
                    autocomplete="new-password" required class="field-input">
            </div>

            <button type="submit" class="btn btn-primary w-full">アカウントを作成する</button>
        </form>

        <p class="mt-5 text-center text-sm">
            作成済みの方は <a href="{{ route('login') }}" class="font-bold text-indigo-700 underline">ログイン</a>
        </p>
    </div>
@endsection
