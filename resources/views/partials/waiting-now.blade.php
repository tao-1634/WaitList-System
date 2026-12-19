{{-- いまの待ち（整理券を受け取る前の人向け）。$counts = ['groups' => 組数, 'people' => 人数の合計]
     ReservationService::waitingCounts の1ゲーム分。組数と人数だけで、名前や番号は出さない。 --}}
@if ($counts['groups'] === 0)
    待ちなし
@else
    <span class="tabular-nums">{{ $counts['groups'] }}</span>組（<span class="tabular-nums">{{ $counts['people'] }}</span>人）待ち
@endif
