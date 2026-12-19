{{--
    スタッフ用の画面の見出し。参加者側の画面（マイページなど）と同じ「英字の小見出し＋見出し」の形にそろえる。
      $eyebrow     … 英字の小見出し（例: STORE BOARD）
      $title       … 見出し
      $description … 見出しの下の説明（なくてもよい）
--}}
<div class="staff-heading">
    <p class="eyebrow">{{ $eyebrow }}</p>
    <h1>{{ $title }}</h1>
    @isset($description)
        <p>{{ $description }}</p>
    @endisset
</div>
