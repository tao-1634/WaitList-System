// スコア入力の画面の「ダーツ盤をタップして計算」。
// 自動で点数を計算できない台のときに、スタッフが目で見て、刺さったところを画面の盤でタップしていくと、
// 残りの点数とラウンド数を計算して、フォームの「ラウンド数」「残りの点数」に自動で入れる。
// サーバーに送るのはラウンド数と残りだけ（本数はサーバーで ラウンド数 × 3 にする）。計算のルールは dart-count.js、盤の形は dart-board.js。

import { drawBoard, hitAt } from './dart-board.js';
import { MISS, compute, isValidThrow, label } from './dart-count.js';

const root = document.getElementById('dart-pad');

if (root) {
    const form = root.closest('form');
    const roundsInput = form.querySelector('#rounds');
    const remainingInput = form.querySelector('#remaining_points');
    const gameRadios = form.querySelectorAll('input[name="game"]');

    const remainingView = root.querySelector('[data-pad="remaining"]');
    const roundView = root.querySelector('[data-pad="round"]');
    const dartsView = root.querySelector('[data-pad="darts"]');
    const slots = root.querySelectorAll('[data-pad="slot"]');
    const message = root.querySelector('[data-pad="message"]');
    const history = root.querySelector('[data-pad="history"]');
    const board = root.querySelector('[data-pad="board"]');
    const missButton = root.querySelector('[data-pad="miss"]');
    const fatBullBox = root.querySelector('[data-pad="fat-bull"]');
    const lastHit = root.querySelector('[data-pad="last"]');
    const undoButton = root.querySelector('[data-pad="undo"]');
    const resetButton = root.querySelector('[data-pad="reset"]');

    // 画面を開き直しても（うっかり再読み込みしても）続きから入れられるように、このタブの中だけに覚えておく
    const STORAGE_KEY = 'staff-dart-pad';
    // 「ブルは全部50」の設定は台ごとに決まっているので、この端末に覚えておく
    const FAT_BULL_KEY = 'staff-dart-pad-fat-bull';

    let throws = load();
    let finished = false;

    function load() {
        try {
            const saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? '[]');
            return Array.isArray(saved) && saved.every(isValidThrow) ? saved : [];
        } catch {
            return [];
        }
    }

    function save() {
        try {
            if (throws.length) sessionStorage.setItem(STORAGE_KEY, JSON.stringify(throws));
            else sessionStorage.removeItem(STORAGE_KEY);
        } catch {
            // プライベートモードなどで保存できなくても、計算はそのまま使える
        }
    }

    function startPoints() {
        const checked = form.querySelector('input[name="game"]:checked');
        return checked ? Number(checked.value) : 301;
    }

    function render({ syncFields }) {
        const result = compute(startPoints(), throws);
        // 上がったあとに押された余分な投げ（ゲームを変えたときなど）は捨てる
        if (result.used < throws.length) throws = throws.slice(0, result.used);

        const last = result.rounds.at(-1);
        // いま入れているラウンド（3投そろっていない、バーストしていない、上がっていない）
        const open = last && !last.bust && !result.finished && last.throws.length < 3 ? last : null;
        const shown = open ?? (result.finished || last?.bust ? last : null);

        remainingView.textContent = result.remaining;
        dartsView.textContent = result.darts;
        // いま何ラウンド目か。ラウンドが終わったら（3投・バースト）、次のラウンドの番号を出す
        roundView.textContent = !last ? 1 : open || result.finished ? result.rounds.length : result.rounds.length + 1;

        slots.forEach((slot, i) => {
            const t = shown?.throws[i];
            slot.textContent = t ? label(t) : '−';
            slot.classList.toggle('text-slate-500', !t);
        });

        if (result.finished) {
            message.textContent = `上がり！ ${result.darts}本で上がりました。`;
            message.className = 'rounded-lg bg-emerald-50 px-3 py-2 text-center font-black text-emerald-900 ring-2 ring-emerald-500';
        } else if (last?.bust) {
            message.textContent = 'バースト（0より下）。このラウンドは0点で、次のラウンドへ。';
            message.className = 'rounded-lg bg-rose-50 px-3 py-2 text-center font-black text-rose-700 ring-2 ring-rose-300';
        } else {
            message.textContent = '';
            message.className = 'hidden';
        }

        // ラウンドごとの内訳（新しい順）。見まちがいに気づけるように
        history.replaceChildren(
            ...result.rounds
                .map((r, i) => {
                    const li = document.createElement('li');
                    li.className = 'flex justify-between gap-3 tabular-nums';
                    const left = document.createElement('span');
                    left.textContent = `R${i + 1}：${r.throws.map(label).join(' ')}`;
                    const right = document.createElement('span');
                    right.textContent = r.bust ? 'バースト' : `${r.scored}点 → 残り${r.remainingAfter}`;
                    if (r.bust) right.className = 'font-bold text-rose-700';
                    li.append(left, right);
                    return li;
                })
                .reverse(),
        );

        // 上がったら、もう入れられない（まちがえたら「1投取り消し」）
        finished = result.finished;
        board.classList.toggle('opacity-40', finished);
        board.setAttribute('aria-disabled', String(finished));
        missButton.disabled = finished;
        lastHit.textContent = throws.length ? `いま入れた1投：${label(throws.at(-1))}` : '刺さったところをタップ';
        undoButton.disabled = throws.length === 0;
        resetButton.disabled = throws.length === 0;

        if (syncFields && throws.length) {
            // 途中のラウンド（1〜2投だけ）や、途中で上がったラウンドも1ラウンドと数える（ダーツマシンの表示と同じ）
            roundsInput.value = result.rounds.length;
            remainingInput.value = result.remaining;
            // 入れ直したことが目で分かるように、一瞬だけ枠を光らせる
            for (const input of [roundsInput, remainingInput]) {
                input.classList.add('ring-2', 'ring-amber-400');
                setTimeout(() => input.classList.remove('ring-2', 'ring-amber-400'), 400);
            }
        }

        save();
    }

    function add(t) {
        if (finished) return;
        throws.push(t);
        render({ syncFields: true });
        if (navigator.vibrate) navigator.vibrate(15);
    }

    // 押したところを一瞬だけ黄色にして、どこが入ったか分かるようにする
    function flash(part) {
        if (!part) return;
        // 続けて押したときに黄色のまま戻らなくならないよう、元の色は最初に1回だけ覚える
        const fill = (part.dataset.fill ??= part.getAttribute('fill'));
        part.setAttribute('fill', '#ffe600');
        setTimeout(() => part.setAttribute('fill', fill), 250);
    }

    drawBoard(board, {
        colors: {
            rim: '#11151f',
            dark: '#1c2233',
            light: '#d9dde6',
            ringA: '#e00000',
            ringB: '#00c6e1',
            wire: '#6b7280',
            number: '#f3f5fa',
        },
    });

    // 盤のタップ。押した位置を盤の座標に直して、何点かを判定する
    board.addEventListener('click', (event) => {
        const matrix = board.getScreenCTM();
        if (!matrix) return;
        const p = new DOMPoint(event.clientX, event.clientY).matrixTransform(matrix.inverse());
        const t = hitAt(p.x, p.y, { fatBull: fatBullBox.checked });
        if (t === null || finished) return; // 外枠（数字のところ）は何もしない
        flash(event.target.closest('[data-hit]'));
        add(t);
    });

    missButton.addEventListener('click', () => add({ mult: 1, num: MISS }));

    try {
        fatBullBox.checked = localStorage.getItem(FAT_BULL_KEY) === '1';
    } catch {
        // 覚えられなくても、毎回チェックすれば使える
    }
    fatBullBox.addEventListener('change', () => {
        try {
            localStorage.setItem(FAT_BULL_KEY, fatBullBox.checked ? '1' : '0');
        } catch {
            // 同上
        }
    });

    undoButton.addEventListener('click', () => {
        throws.pop();
        render({ syncFields: true });
        if (!throws.length) {
            roundsInput.value = '';
            remainingInput.value = '';
        }
    });

    resetButton.addEventListener('click', () => {
        if (!confirm('入れた投げを全部消して、最初からやり直します。よろしいですか？')) return;
        throws = [];
        roundsInput.value = '';
        remainingInput.value = '';
        render({ syncFields: false });
    });

    // 開いたら、盤が画面に収まるように、この部分を画面の上までスクロールする（スマホで盤が下に切れないように）
    root.addEventListener('toggle', () => {
        if (root.open) root.scrollIntoView({ block: 'start', behavior: 'smooth' });
    });

    // ゲーム（301 / 501）を変えたら、計算し直す
    gameRadios.forEach((r) => r.addEventListener('change', () => render({ syncFields: true })));

    // 「記録する」を押したら、次の人のために消しておく
    form.addEventListener('submit', (event) => {
        // ほかの処理（プレイした人を選んでいないなど）で送信が止められたときは、消さない
        setTimeout(() => {
            if (!event.defaultPrevented) sessionStorage.removeItem(STORAGE_KEY);
        });
    });

    // 続きが残っていたら、開いた状態で見せる。
    // フォームに値が入っているとき（入力エラーで戻ってきたときなど）は、その値を優先して触らない
    if (throws.length) root.open = true;
    render({ syncFields: !roundsInput.value && !remainingInput.value });
}
