{{-- 会員証QR（入店のときと、スコアを記録してもらうときに見せる） --}}
<section class="dashboard-card member-card" aria-labelledby="member-card-title">
    <div class="dashboard-card-heading">
        <p class="eyebrow">MEMBER PASS</p>
        <h2 id="member-card-title">会員証QRコード</h2>
        <p>入店のときと、ダーツのスコアを記録するときに、お店で見せてください。</p>
    </div>
    <div class="dashboard-qr-frame">
        {{-- ライブラリが作ったSVG。中身はランダムな文字列だけなので、そのまま出力してよい。 --}}
        <div id="dashboard-qr" class="w-48 max-w-full [&>svg]:h-auto [&>svg]:w-full" aria-label="会員証QRコード">{!! $qrSvg !!}</div>
    </div>
    <p class="dashboard-member-code-label">ニックネーム</p>
    <p class="dashboard-member-code">{{ $user->nickname }}</p>
</section>
