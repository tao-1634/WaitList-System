// 整理券を受け取る画面で、選んだゲームの人数の上限を超える人数を選べないようにする。
//   ゲームの選択肢: <input type="radio" name="game_type" data-max-party="2">
//   人数の欄:       <div data-party-size> の中の <select name="party_size">
// 上限を超える人数が送られても、サーバー側でも止める（これは押しまちがいを防ぐための補助）。

const field = document.querySelector('[data-party-size]');
const form = field?.closest('form');
const select = field?.querySelector('select[name="party_size"]');

if (form && select) {
    const radios = [...form.querySelectorAll('input[name="game_type"][data-max-party]')];
    const maxLabel = field.querySelector('[data-party-size-max]');
    const note = field.querySelector('[data-party-size-note]');

    const apply = () => {
        const checked = radios.find((radio) => radio.checked);
        if (!checked) return;

        const max = Number(checked.dataset.maxParty) || select.options.length;
        [...select.options].forEach((option) => {
            option.disabled = Number(option.value) > max;
            option.hidden = option.disabled;
        });
        // 選んでいた人数が上限を超えたら、上限の人数にする
        if (Number(select.value) > max) {
            select.value = String(max);
        }

        if (maxLabel) maxLabel.textContent = `最大${max}人`;
        if (note) note.textContent = `ご利用人数は1〜${max}人から選択できます。`;
    };

    radios.forEach((radio) => radio.addEventListener('change', apply));
    apply();
}
