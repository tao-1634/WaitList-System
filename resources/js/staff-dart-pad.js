// スコア入力の画面の「ダーツ盤をタップして計算」。
// 自動で点数を計算できない台のときに、スタッフが目で見て、刺さったところを画面の盤でタップしていくと、
// 残りの点数とラウンド数を計算して、フォームの「ラウンド数」「残りの点数」に自動で入れる。
// サーバーに送るのはラウンド数と残りだけ（本数はサーバーで ラウンド数 × 3 にする）。計算のルールは dart-count.js、盤の形は dart-board.js。
//
// 何人かをまとめて記録するとき（staff-score.js で何人も選んだとき）は、1人ずつ別々に投げを覚えて計算し、
// 「投げている人」のボタンで切り替える。ラウンドが終わったら（3投・バースト）、次の人に自動で切り替える（チェックで切れる）。
// 「1投取り消し」は、だれの分でも、最後に入れた1投を取り消す（自動で切り替わったあとでも戻せるように）。
//
// 入れた投げは、電源が入らない台の横に置く「点数の表示画面」にも送る（DartDisplayController。表示だけで、記録はされない）。
// 送るのは、この盤タップを開いたとき・投げが入っているときだけ（電源の入る台の記録だけをしているときは送らない）。
// 「記録する」を押したら、表示を消す。

import { drawBoard, hitAt } from './dart-board.js';
import { MISS, compute, isValidThrow, label } from './dart-count.js';

const root = document.getElementById('dart-pad');

if (root) {
    const form = root.closest('form');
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
    const playerButtons = root.querySelector('[data-pad="players"]');
    const noPlayer = root.querySelector('[data-pad="no-player"]');
    const autoNextArea = root.querySelector('[data-pad="auto-next-area"]');
    const autoNextBox = root.querySelector('[data-pad="auto-next"]');
    const displayStatus = root.querySelector('[data-pad="display-status"]');
    const displayUrl = root.dataset.displayUrl;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    // 画面を開き直しても（うっかり再読み込みしても）続きから入れられるように、このタブの中だけに覚えておく
    const STORAGE_KEY = 'staff-dart-pad-players';
    // 「ブルは全部50」の設定は台ごとに決まっているので、この端末に覚えておく
    const FAT_BULL_KEY = 'staff-dart-pad-fat-bull';
    const AUTO_NEXT_KEY = 'staff-dart-pad-auto-next';

    // 人ごとの投げ（キーは users.id の文字列）と、入れた順（取り消し用。入れた人のIDを並べる）
    let throwsBy = {};
    let order = [];
    let target = null; // いま投げている人のID
    let finished = false;

    // 表示画面に最後に送った中身（同じなら送らない）。まだ1回も送っていなければ null
    let lastSent = null;
    let displayTimer = null;
    let retryTimer = null;

    load();
    // 1人ずつ入力していたころの保存データ（形が違うので使わない）
    try {
        sessionStorage.removeItem('staff-dart-pad');
    } catch {
        // 消せなくても困らない
    }

    function load() {
        try {
            const saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? 'null');
            if (!saved || typeof saved !== 'object' || typeof saved.throws !== 'object' || saved.throws === null) return;
            for (const [id, list] of Object.entries(saved.throws)) {
                if (Array.isArray(list) && list.every(isValidThrow)) throwsBy[id] = list;
            }
            order = Array.isArray(saved.order) ? saved.order.filter((id) => typeof id === 'string' && throwsBy[id]) : [];
            target = typeof saved.target === 'string' ? saved.target : null;
        } catch {
            throwsBy = {};
            order = [];
        }
    }

    function save() {
        try {
            const any = Object.values(throwsBy).some((list) => list.length);
            if (any) sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ throws: throwsBy, order, target }));
            else sessionStorage.removeItem(STORAGE_KEY);
        } catch {
            // プライベートモードなどで保存できなくても、計算はそのまま使える
        }
    }

    // 上で選んでいる人（staff-score.js が作った行）。画面の並び順
    function players() {
        return [...form.querySelectorAll('#score-rows [data-row]')].map((row) => ({
            id: row.dataset.playerId,
            nickname: row.dataset.playerName,
            rounds: row.querySelector('[data-field="rounds"]'),
            remaining: row.querySelector('[data-field="remaining_points"]'),
            row,
        }));
    }

    function current() {
        return players().find((p) => p.id === target) ?? null;
    }

    function throwsOf(id) {
        return (throwsBy[id] ??= []);
    }

    function startPoints() {
        const checked = form.querySelector('input[name="game"]:checked');
        return checked ? Number(checked.value) : 301;
    }

    // その人の計算結果。上がったあとに押された余分な投げ（ゲームを変えたときなど）は捨てる
    function resultOf(id) {
        const result = compute(startPoints(), throwsOf(id));
        if (result.used < throwsBy[id].length) throwsBy[id] = throwsBy[id].slice(0, result.used);
        return result;
    }

    // その人の欄（ラウンド数・残り）に、計算した数字を入れる
    function writeFields(player, { flashFields }) {
        const list = throwsOf(player.id);
        if (!list.length) return;
        const result = resultOf(player.id);
        // 途中のラウンド（1〜2投だけ）や、途中で上がったラウンドも1ラウンドと数える（ダーツマシンの表示と同じ）
        player.rounds.value = result.rounds.length;
        player.remaining.value = result.remaining;
        if (!flashFields) return;
        // 入れ直したことが目で分かるように、一瞬だけ枠を光らせる
        for (const input of [player.rounds, player.remaining]) {
            input.classList.add('ring-2', 'ring-amber-400');
            setTimeout(() => input.classList.remove('ring-2', 'ring-amber-400'), 400);
        }
    }

    function clearFields(player) {
        player.rounds.value = '';
        player.remaining.value = '';
    }

    // 「投げている人」のボタン（名前と残り）
    function renderPlayers(list) {
        noPlayer.classList.toggle('hidden', list.length > 0);
        autoNextArea.classList.toggle('hidden', list.length < 2);
        autoNextArea.classList.toggle('flex', list.length >= 2);

        playerButtons.replaceChildren(
            ...list.map((p) => {
                const button = document.createElement('button');
                button.type = 'button';
                const on = p.id === target;
                button.setAttribute('aria-pressed', String(on));
                button.className = on
                    ? 'min-h-11 rounded-lg bg-indigo-600 px-3 text-base font-black text-white ring-2 ring-amber-400'
                    : 'min-h-11 rounded-lg bg-white px-3 text-base font-bold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50';
                const result = resultOf(p.id);
                button.textContent = `${p.nickname}　${result.finished ? '上がり' : '残り' + result.remaining}`;
                button.addEventListener('click', () => {
                    target = p.id;
                    render();
                });
                return button;
            }),
        );

        // 上の行にも「盤タップ中」の印を出す（どの人の欄に入るか分かるように）
        for (const p of list) {
            p.row.querySelector('[data-row-pad-mark]')?.classList.toggle('hidden', !(p.id === target && root.open));
        }
    }

    function render() {
        const list = players();
        if (!list.some((p) => p.id === target)) target = list[0]?.id ?? null;
        renderPlayers(list);

        const throws = target ? throwsOf(target) : [];
        const result = target ? resultOf(target) : compute(startPoints(), []);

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

        // 上がったら、もう入れられない（まちがえたら「1投取り消し」）。だれも選んでいないときも入れられない
        finished = result.finished;
        const locked = finished || target === null;
        board.classList.toggle('opacity-40', locked);
        board.setAttribute('aria-disabled', String(locked));
        missButton.disabled = locked;
        // 何人かいるときは、だれの番かを盤のすぐ上にも出す（スマホで「投げている人」のボタンが画面の外に出ても分かるように）
        const who = list.length >= 2 && current() ? `${current().nickname}様の番：` : '';
        lastHit.textContent = target === null ? '先に上の「プレイした人」を選んでください' : who + (throws.length ? `いま入れた1投：${label(throws.at(-1))}` : '刺さったところをタップ');
        undoButton.disabled = lastUndoable() < 0;
        resetButton.disabled = throws.length === 0;

        save();
        scheduleDisplay();
    }

    // ---- 台の横の「点数の表示画面」に送る ----
    function displayState() {
        return {
            start: startPoints(),
            players: players().map((p) => ({ id: Number(p.id), throws: throwsBy[p.id] ?? [] })),
            current: target === null ? null : Number(target),
        };
    }

    function scheduleDisplay() {
        if (!displayUrl) return;
        const hasThrows = players().some((p) => throwsBy[p.id]?.length);
        if (!root.open && !hasThrows && lastSent === null) return;
        // 続けてタップしたときは、まとめて1回だけ送る
        clearTimeout(displayTimer);
        displayTimer = setTimeout(() => sendDisplay(displayState()), 250);
    }

    async function sendDisplay(state, { keepalive = false } = {}) {
        const body = JSON.stringify(state);
        if (body === lastSent) return;
        lastSent = body;
        clearTimeout(retryTimer);
        try {
            const response = await fetch(displayUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body,
                keepalive,
            });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            if (displayStatus) {
                const time = new Date().toLocaleTimeString('ja-JP', { hour12: false });
                displayStatus.textContent = `表示の画面に送りました（${time}）`;
                displayStatus.className = 'mt-1 text-xs font-bold text-emerald-700';
            }
        } catch {
            if (keepalive) return;
            // 次に送るときに、同じ中身でも送り直す。少し待って、もう一度送る
            if (lastSent === body) lastSent = null;
            if (displayStatus) {
                displayStatus.textContent = '表示の画面に送れませんでした（電波・ログイン切れ）。数秒後にもう一度送ります。';
                displayStatus.className = 'mt-1 text-xs font-bold text-rose-700';
            }
            retryTimer = setTimeout(() => {
                if (lastSent === null) sendDisplay(displayState());
            }, 3000);
        }
    }

    // ラウンドが終わったら、次の人（上がっていない人）に切り替える
    function moveToNext() {
        const list = players();
        if (list.length < 2 || !autoNextBox.checked) return;
        const at = list.findIndex((p) => p.id === target);
        for (let step = 1; step < list.length; step++) {
            const next = list[(at + step) % list.length];
            if (!resultOf(next.id).finished) {
                target = next.id;
                return;
            }
        }
    }

    function add(t) {
        const player = current();
        if (finished || !player) return;
        throwsOf(player.id).push(t);
        order.push(player.id);

        const result = resultOf(player.id);
        writeFields(player, { flashFields: true });

        const last = result.rounds.at(-1);
        if (!result.finished && (last.bust || last.throws.length === 3)) moveToNext();

        render();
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
        if (t === null || finished || target === null) return; // 外枠（数字のところ）は何もしない
        flash(event.target.closest('[data-hit]'));
        add(t);
    });

    missButton.addEventListener('click', () => add({ mult: 1, num: MISS }));

    try {
        fatBullBox.checked = localStorage.getItem(FAT_BULL_KEY) === '1';
        autoNextBox.checked = localStorage.getItem(AUTO_NEXT_KEY) !== '0';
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
    autoNextBox.addEventListener('change', () => {
        try {
            localStorage.setItem(AUTO_NEXT_KEY, autoNextBox.checked ? '1' : '0');
        } catch {
            // 同上
        }
    });

    // 最後に入れた1投を取り消す（だれの分でも。いま選んでいる人の中で）。取り消した人に切り替える
    function lastUndoable() {
        const ids = new Set(players().map((p) => p.id));
        for (let i = order.length - 1; i >= 0; i--) {
            if (ids.has(order[i]) && throwsBy[order[i]]?.length) return i;
        }
        return -1;
    }

    undoButton.addEventListener('click', () => {
        const at = lastUndoable();
        if (at < 0) return;
        const [id] = order.splice(at, 1);
        throwsBy[id].pop();
        target = id;

        const player = current();
        if (player) {
            if (throwsBy[id].length) writeFields(player, { flashFields: true });
            else clearFields(player);
        }
        render();
    });

    // いま投げている人の分だけを消す
    resetButton.addEventListener('click', () => {
        const player = current();
        if (!player) return;
        if (!confirm(`${player.nickname}様の入れた投げを全部消して、最初からやり直します。よろしいですか？`)) return;
        throwsBy[player.id] = [];
        order = order.filter((id) => id !== player.id);
        clearFields(player);
        render();
    });

    // 開いたら、盤が画面に収まるように、この部分を画面の上までスクロールする（スマホで盤が下に切れないように）
    root.addEventListener('toggle', () => {
        if (root.open) root.scrollIntoView({ block: 'start', behavior: 'smooth' });
        render();
    });

    // ゲーム（301 / 501）を変えたら、全員分を計算し直す
    gameRadios.forEach((r) =>
        r.addEventListener('change', () => {
            for (const p of players()) writeFields(p, { flashFields: true });
            render();
        }),
    );

    // 上で選んでいる人が変わったとき（足した・外した）。
    // 外した人の投げは捨てる。足した人に続きが残っていたら（うっかり再読み込みしたあとなど）、その人の欄に入れ直す
    form.addEventListener('score-players-change', (event) => {
        const removed = event.detail?.removed;
        if (removed != null) {
            delete throwsBy[removed];
            order = order.filter((id) => id !== removed);
        }
        for (const p of players()) {
            if (!p.rounds.value && !p.remaining.value) writeFields(p, { flashFields: false });
        }
        render();
    });

    // 「記録する」を押したら、次の組のために消しておく
    form.addEventListener('submit', (event) => {
        // ほかの処理（プレイした人を選んでいないなど）で送信が止められたときは、消さない
        setTimeout(() => {
            if (event.defaultPrevented) return;
            sessionStorage.removeItem(STORAGE_KEY);
            // 台の横の表示も消す（ページを移る途中でも届くように keepalive で送る）
            if (lastSent !== null) {
                clearTimeout(displayTimer);
                sendDisplay({ start: startPoints(), players: [], current: null }, { keepalive: true });
            }
        });
    });

    // 続きが残っていたら、開いた状態で見せる。
    // 欄に値が入っている人（入力エラーで戻ってきたときなど）は、その値を優先して触らない
    for (const p of players()) {
        if (!p.rounds.value && !p.remaining.value) writeFields(p, { flashFields: false });
    }
    if (players().some((p) => throwsBy[p.id]?.length)) root.open = true;
    render();
}
