// 電源が入らないダーツ台の横に置く、点数の表示画面（/darts/display）。
//
//   - data-interval 秒おきに、スタッフが盤タップで入れた投げ（JSON）を取りに行って、人ごとのカードを作り直す
//   - 残りの点数などの計算は、盤タップと同じ dart-count.js で行う（スタッフの画面と必ず同じ数字になる）
//   - いま投げている人のカードを黄色の枠で目立たせる。点数が変わったカードは一瞬光らせる
//   - つながらないときは、前の表示を出したまま、下にお知らせを出す
//   - 画面が暗くならないようにする（Wake Lock）。全画面ボタン（全画面にできるブラウザだけ）
//
// ニックネームは参加者が自由に付けた文字なので、innerHTML ではなく textContent で入れる。

import { compute, label } from './dart-count.js';

const root = document.getElementById('darts-display');

if (root) {
    const playersView = document.getElementById('dd-players');
    const empty = document.getElementById('dd-empty');
    const gameView = document.getElementById('dd-game');
    const updated = document.getElementById('dd-updated');
    const error = document.getElementById('dd-error');
    const interval = Math.max(1, Number(root.dataset.interval) || 2) * 1000;

    let lastJson = '';
    let lastState = null;
    // 人（並び順）ごとの、前に出した残りと本数。変わったカードを光らせる
    let previous = [];

    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };

    // 何列・何行に並べるか。横向きは横に4人まで、縦向きは3人までは縦1列
    function layout(count) {
        const landscape = window.innerWidth >= window.innerHeight;
        const cols = landscape ? Math.min(count, 4) : count <= 3 ? 1 : 2;
        playersView.style.setProperty('--cols', String(Math.max(cols, 1)));
        playersView.style.setProperty('--rows', String(Math.max(Math.ceil(count / Math.max(cols, 1)), 1)));
    }

    function card(player, index, state) {
        const result = compute(state.start, player.throws);
        const isCurrent = state.current === index;
        const last = result.rounds.at(-1);
        const open = last && !last.bust && !result.finished && last.throws.length < 3 ? last : null;
        // いま投げている人：入れている途中のラウンド（終わったら空にして次のラウンドを待つ）。
        // ほかの人：最後に投げたラウンド（何が入ったか見えるように）
        const shown = isCurrent ? (open ?? (result.finished || last?.bust ? last : null)) : last;
        const round = !last ? 1 : open || result.finished ? result.rounds.length : result.rounds.length + 1;

        const node = el('article', 'dd-card');
        if (isCurrent) node.classList.add('is-current');
        if (result.finished) node.classList.add('is-finished');

        const head = el('div', 'dd-card-head');
        head.append(el('p', 'dd-name', player.nickname));
        if (isCurrent && !result.finished) head.append(el('span', 'dd-badge', '投げる番'));
        node.append(head);

        node.append(el('p', 'dd-remaining', result.finished ? '0' : String(result.remaining)));

        // いま投げている人は「いま何ラウンド目か」。ほかの人は、下の3投が何ラウンド目のものか
        let status = isCurrent || !last ? `ラウンド ${round}` : `ラウンド ${result.rounds.length} の結果`;
        if (result.finished) status = `上がり！ ${result.rounds.length}ラウンド`;
        node.append(el('p', 'dd-meta', status));

        const slots = el('div', 'dd-slots');
        for (let i = 0; i < 3; i++) {
            const t = shown?.throws[i];
            const slot = el('span', 'dd-slot', t ? label(t) : '−');
            if (!t) slot.classList.add('is-empty');
            slots.append(slot);
        }
        node.append(slots);

        if (last?.bust && !result.finished && !(isCurrent && open)) {
            node.append(el('p', 'dd-bust', 'バースト（このラウンドは0点）'));
        }

        const before = previous[index];
        if (before && before.nickname === player.nickname && before.darts !== result.darts) {
            node.classList.add('is-changed');
        }
        return { node, snapshot: { nickname: player.nickname, darts: result.darts } };
    }

    function render(state) {
        lastState = state;
        gameView.textContent = String(state.start);
        updated.textContent = state.updated_at;

        const players = Array.isArray(state.players) ? state.players : [];
        playersView.hidden = players.length === 0;
        empty.hidden = players.length !== 0;
        layout(players.length);

        const built = players.map((p, i) => card(p, i, state));
        playersView.replaceChildren(...built.map((b) => b.node));
        previous = built.map((b) => b.snapshot);
    }

    function showError(message) {
        error.textContent = message;
        error.hidden = message === '';
    }

    async function refresh() {
        try {
            const response = await fetch(root.dataset.url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            if (response.status === 403) {
                showError('このURLは使えません。スタッフのスコア入力画面のQRコードから開き直してください。');
                return;
            }
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const text = await response.text();
            showError('');
            if (text === lastJson) return; // 変わっていなければ作り直さない（光らせない）
            lastJson = text;
            render(JSON.parse(text));
        } catch {
            showError('サーバーにつながりません。前の表示のままです。');
        }
    }

    refresh();
    let timer = setInterval(refresh, interval);
    document.addEventListener('visibilitychange', () => {
        clearInterval(timer);
        if (document.visibilityState === 'visible') {
            refresh();
            timer = setInterval(refresh, interval);
            requestWakeLock();
        }
    });

    // 向きを変えたら、並べ方だけ直す
    window.addEventListener('resize', () => {
        if (lastState) layout(lastState.players?.length ?? 0);
    });

    // ---- 画面が暗くならないようにする（対応しているブラウザだけ） ----
    async function requestWakeLock() {
        try {
            await navigator.wakeLock?.request('screen');
        } catch {
            // 断られたときは、端末の設定で自動ロックを「なし」にする
        }
    }
    requestWakeLock();

    // ---- 全画面ボタン（全画面にできるブラウザだけ出す。全画面のあいだは消す） ----
    const button = document.getElementById('dd-fullscreen');
    if (document.fullscreenEnabled) {
        const update = () => {
            button.hidden = document.fullscreenElement !== null;
        };
        button.addEventListener('click', () => {
            document.documentElement.requestFullscreen().catch(() => {});
        });
        document.addEventListener('fullscreenchange', update);
        update();
    }
}
