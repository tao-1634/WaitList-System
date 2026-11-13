{{-- 会員証QR（入店のときと、スコアを記録してもらうときに見せる） --}}
<section class="card text-center">
    <h2 class="text-base font-bold">会員証QRコード</h2>
    <p class="mt-1 text-sm text-slate-500">入店のときと、ダーツのスコアを記録するときに、お店で見せてください。</p>
    <div class="mx-auto mt-3 w-52 max-w-full [&>svg]:h-auto [&>svg]:w-full">
        {{-- ライブラリが作ったSVG。中身はランダムな文字列だけなので、そのまま出力してよい。 --}}
        {!! $qrSvg !!}
    </div>
    <p class="mt-2 text-sm font-bold">{{ $user->nickname }}</p>
</section>
