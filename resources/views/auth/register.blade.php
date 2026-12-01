@extends('layouts.app')

@section('title', 'アカウント作成')

@section('content')
    <section class="hero">
        <div class="auth-card">
            <div class="card-heading">
                <p class="eyebrow">JOIN THE FESTIVAL</p>
                <h1>アカウント作成</h1>
                <p>整理券の受け取りと、ダーツのランキングへの参加に使います。同じ組の方も、ランキングに載るには1人ずつ作成してください。</p>
            </div>

            @if (str_contains((string) session('url.intended'), '/join/'))
                {{-- 同行者用QRコードを読んで来た人への案内 --}}
                <p class="site-status">アカウントを作成すると、同行者として参加する画面に戻ります。</p>
            @endif

            <form method="POST" action="{{ route('register') }}">
                @csrf

                <label for="nickname">ニックネーム</label>
                <input id="nickname" name="nickname" type="text" value="{{ is_string(old('nickname')) ? old('nickname') : '' }}"
                    maxlength="20" autocomplete="username" placeholder="例：さくら" required>
                <p class="input-hint">20文字まで。お店での呼び出しと、ランキングに表示されます。本名は入れないでください。</p>

                <label for="password">パスワード</label>
                <div class="password-field">
                    <input id="password" name="password" type="password" minlength="8"
                        autocomplete="new-password" placeholder="8文字以上" required>
                    @include('partials.password-toggle', ['target' => 'password'])
                </div>
                <p class="input-hint">8文字以上。忘れると再発行できないので、メモしておいてください。</p>

                <label for="password_confirmation">パスワード（もう一度）</label>
                <div class="password-field">
                    <input id="password_confirmation" name="password_confirmation" type="password" minlength="8"
                        autocomplete="new-password" placeholder="もう一度入力" required>
                    @include('partials.password-toggle', ['target' => 'password_confirmation'])
                </div>

                <button class="primary-button" type="submit">アカウントを作成する <span aria-hidden="true">→</span></button>
            </form>

            <p class="switch-prompt">
                作成済みの方は <a class="text-button" href="{{ route('login') }}">ログイン</a>
            </p>

            <div class="card-footer">
                <span>学園祭 整理券システム</span>
                <span aria-hidden="true">✳</span>
            </div>
        </div>
    </section>
@endsection
