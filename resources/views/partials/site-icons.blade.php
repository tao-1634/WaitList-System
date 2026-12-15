{{--
    サイトのアイコン（ブラウザのタブ・ブックマーク・スマホのホーム画面）。<head> の中で読み込む。
    画像はすべて public/ にある（緑の角丸の上に、ダーツとビリヤードの白い絵）。
    - favicon.ico：古いブラウザや、/favicon.ico を直接見に来るもの向け（16・32・48px入り）
    - favicon-32x32.png：ふつうのブラウザのタブ用
    - apple-touch-icon.png：iPhone・iPad の「ホーム画面に追加」用（iOSが角を丸めるので、正方形で塗りつぶしてある）
    - site.webmanifest：Android の「ホーム画面に追加」用（192・512px と、切り抜かれても欠けない maskable 版）
      ページごとに別の manifest にしたいときは、@include('partials.site-icons', ['manifest' => 'scan.webmanifest']) のように渡す
      （スキャン専用の画面は、ホーム画面のアイコンからその画面を全画面で開く scan.webmanifest を使う）
--}}
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
<link rel="icon" href="{{ asset('favicon-32x32.png') }}" type="image/png" sizes="32x32">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
<link rel="manifest" href="{{ asset($manifest ?? 'site.webmanifest') }}">
