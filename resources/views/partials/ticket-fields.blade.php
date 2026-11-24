{{-- 整理券の入力項目（ゲームと人数）。整理券を受け取る画面（reservations/create.blade.php）で使う。 --}}
<fieldset>
    <legend class="field-label">ゲーム</legend>
    <div class="grid grid-cols-2 gap-3">
        @foreach ($games as $game)
            <label class="flex min-h-12 cursor-pointer items-center justify-center rounded-xl bg-white px-3 text-base font-bold ring-1 ring-slate-300 has-checked:bg-indigo-50 has-checked:text-indigo-800 has-checked:ring-2 has-checked:ring-indigo-600">
                <input type="radio" name="game_type" value="{{ $game->value }}" class="sr-only" required
                    @checked(old('game_type') === $game->value)>
                {{ $game->label() }}
            </label>
        @endforeach
    </div>
</fieldset>

<div>
    <label for="party_size" class="field-label">人数</label>
    <select id="party_size" name="party_size" class="field-input" required>
        @for ($n = 1; $n <= $maxPartySize; $n++)
            <option value="{{ $n }}" @selected((int) old('party_size', 1) === $n)>{{ $n }}人</option>
        @endfor
    </select>
</div>
