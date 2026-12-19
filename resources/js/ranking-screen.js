// プロジェクターに映すランキングの画面（/staff/ranking/screen）。
//
//   - data-interval 秒おきに、最新のランキング（JSON）を取りに行って、表を作り直す
//   - 前の表示より順位が上がった人・新しく上位に入った人の行を、しばらく光らせる
//   - つながらないとき・ログインが切れたときは、前の順位を出したまま、右下にお知らせを出す
//   - マウスを動かさないとカーソルを消す。画面が暗くならないようにする（Wake Lock）
//
// ニックネームは参加者が自由に付けた文字なので、innerHTML ではなく textContent で入れる
// （<script> などを書かれても、ただの文字として出る）。

const root = document.getElementById('ranking-screen');

/** 順位が上がった印（rs-up）を付けておく時間 */
const HIGHLIGHT_MS = 60_000;

if (root) {
    const list = document.getElementById('rs-list');
    const empty = document.getElementById('rs-empty');
    const total = document.getElementById('rs-total');
    const updated = document.getElementById('rs-updated');
    const error = document.getElementById('rs-error');
    const interval = Math.max(5, Number(root.dataset.interval) || 15) * 1000;

    // 人（id）ごとの、前に表示した順位
    // （最初はサーバーが作った表示を「前の順位」にする）
    let previousRanks = new Map(
        [...list.querySelectorAll('.rs-row')].map((row) => [row.dataset.id, Number(row.dataset.rank)]),
    );
    // 人（id）ごとの、光らせ終わる時刻
    const highlightUntil = new Map();

    function makeRow(entry, now) {
        const row = document.createElement('li');
        row.className = 'rs-row';
        row.dataset.id = String(entry.id);
        row.dataset.rank = String(entry.rank);

        const cell = (className, text) => {
            const span = document.createElement('span');
            span.className = className;
            span.textContent = text;
            row.append(span);
            return span;
        };
        cell('rs-rank', String(entry.rank));
        cell('rs-name', entry.nickname);
        cell('rs-plays', `${entry.plays}回`);
        const ppd = cell('rs-ppd', entry.ppd);
        const label = document.createElement('small');
        label.textContent = 'PPD';
        ppd.prepend(label);

        if ((highlightUntil.get(row.dataset.id) ?? 0) > now) {
            row.classList.add('rs-up');
        }
        return row;
    }

    function render(data) {
        const now = Date.now();

        for (const entry of data.entries) {
            const id = String(entry.id);
            const before = previousRanks.get(id);
            // 上位に新しく入った、または順位が上がった（同じ順位の人が増えて並んだだけのときは光らせない）
            if (before === undefined || entry.rank < before) {
                highlightUntil.set(id, now + HIGHLIGHT_MS);
            }
        }
        previousRanks = new Map(data.entries.map((entry) => [String(entry.id), entry.rank]));

        list.replaceChildren(...data.entries.map((entry) => makeRow(entry, now)));
        list.hidden = data.entries.length === 0;
        empty.hidden = data.entries.length !== 0;
        total.textContent = String(data.total);
        updated.textContent = data.updated_at;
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
            // ログインが切れると、ログイン画面（HTML）に移されるか 401 が返る
            if (response.status === 401 || response.redirected || !response.headers.get('content-type')?.includes('application/json')) {
                showError('ログインが切れました。スタッフのアカウントでログインし直してください。');
                return;
            }
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            render(await response.json());
            showError('');
        } catch {
            showError('サーバーにつながりません。前の順位を表示しています。');
        }
    }

    // 画面を開いたまま、ずっと更新し続ける。タブが裏にあるあいだは止め、戻ったらすぐ更新する
    let timer = setInterval(refresh, interval);
    document.addEventListener('visibilitychange', () => {
        clearInterval(timer);
        if (document.visibilityState === 'visible') {
            refresh();
            timer = setInterval(refresh, interval);
            requestWakeLock();
        }
    });

    // ---- 画面が暗くならないようにする（対応しているブラウザだけ。Chrome・Edge・Safari 16.4 以降） ----
    async function requestWakeLock() {
        try {
            await navigator.wakeLock?.request('screen');
        } catch {
            // 電池が少ないときなどは断られる。そのときはパソコンの設定でスリープしないようにする
        }
    }
    requestWakeLock();

    // ---- マウスを3秒動かさないと、カーソルを消す ----
    let idleTimer;
    const wake = () => {
        document.body.classList.remove('rs-idle');
        clearTimeout(idleTimer);
        idleTimer = setTimeout(() => document.body.classList.add('rs-idle'), 3000);
    };
    document.addEventListener('mousemove', wake);
    wake();

    // ---- 全画面ボタン（全画面にできるブラウザだけ出す。全画面のあいだは消す） ----
    const button = document.getElementById('rs-fullscreen');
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
