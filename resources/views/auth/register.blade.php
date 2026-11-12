@extends('layouts.app')

@section('title', '整理券を受け取る')

@section('content')
    <div class="mx-auto max-w-md">
        <h1 class="mb-1 text-2xl font-bold">整理券を受け取る</h1>
        <p class="mb-5 text-sm text-slate-600">登録すると、その場で整理券が発行されます。</p>

        @unless ($isOpen)
            <div class="card mb-5">
                <p class="font-bold text-rose-700">ただいま受付時間外です。</p>
                @if ($receptionLabels)
                    <p class="mt-2 text-sm text-slate-600">受付時間：{{ implode(' ／ ', $receptionLabels) }}</p>
                @endif
            </div>
        @endunless

        <form method="POST" action="{{ route('register') }}" class="card space-y-5">
            @csrf

            <div>
                <label for="nickname" class="field-label">ニックネーム</label>
                <input id="nickname" name="nickname" type="text" value="{{ old('nickname') }}" maxlength="20"
                    autocomplete="username" required class="field-input">
                <p class="mt-1 text-xs text-slate-500">20文字まで。お店で呼ぶときに使います。本名は入れないでください。</p>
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

            @include('partials.ticket-fields')

            <button type="submit" class="btn btn-primary w-full" @disabled(! $isOpen)>登録して整理券を受け取る</button>
        </form>

        <p class="mt-5 text-center text-sm">
            登録済みの方は <a href="{{ route('login') }}" class="font-bold text-indigo-700 underline">ログイン</a>
        </p>
    </div>
@endsection
