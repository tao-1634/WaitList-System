@extends('layouts.app')

@section('title', 'ログイン')

@section('content')
    <section class="hero">
        <div class="auth-card">
            <div class="card-heading">
                <p class="eyebrow">WELCOME BACK</p>
                <h1>ログイン</h1>
                <p>登録したニックネームとパスワードを入力してください。</p>
            </div>

            @if (str_contains((string) session('url.intended'), '/join/'))
                {{-- 同行者用QRコードを読んで来た人への案内 --}}
                <p class="site-status">ログインすると、同行者として参加する画面に戻ります。</p>
            @endif

            <form method="POST" action="{{ route('login') }}">
                @csrf

                <label for="nickname">ニックネーム</label>
                <input id="nickname" name="nickname" type="text" value="{{ is_string(old('nickname')) ? old('nickname') : '' }}"
                    maxlength="20" autocomplete="username" placeholder="例：さくら" required autofocus>

                <label for="password">パスワード</label>
                <div class="password-field">
                    <input id="password" name="password" type="password" autocomplete="current-password"
                        placeholder="パスワードを入力" required>
                    @include('partials.password-toggle', ['target' => 'password'])
                </div>

                <button class="primary-button" type="submit">ログイン <span aria-hidden="true">→</span></button>
            </form>

            <p class="switch-prompt">
                はじめての方は <a class="text-button" href="{{ route('register') }}">アカウント作成</a>
            </p>

            <div class="card-footer">
                <span>学園祭 整理券システム</span>
                <span aria-hidden="true">✳</span>
            </div>
        </div>
    </section>
@endsection
