// 店の外のiPadに映す、呼び出し中の番号だけの画面（/calls）。
//
//   - data-interval 秒おきに、いま呼び出し中の番号（JSON）を取りに行って、ゲームごとの番号を作り直す
//   - 前の表示になかった番号（新しく呼んだ番号）を、しばらく光らせる
//   - つながらないときは、前の番号を出したまま、下にお知らせを出す
//   - 画面が暗くならないようにする（Wake Lock）。全画面にできる端末では「全画面にする」ボタンを出す
//
// この画面はログインなしで開く閲覧専用の画面。ここから書きかえの通信（POST など）はしない。
// 番号は数字だけだが、念のため innerHTML ではなく textContent で入れる。

const root = document.getElementById('calls-screen');

/** 新しく呼んだ番号の印（cs-new）を付けておく時間 */
const HIGHLIGHT_MS = 60_000;

if (root) {
    const updated = document.getElementById('cs-updated');
    const error = document.getElementById('cs-error');
    const interval = Math.max(5, Number(root.dataset.interval) || 10) * 1000;

    /** 番号ごとの、光らせ終わる時刻（最初に表示した番号は光らせない） */
    const highlightUntil = new Map();
    /** 前に表示した番号（最初はサーバーが作った表示） */
    let previous = new Set([...root.querySelectorAll('.cs-number')].map((el) => el.dataset.number));

    function render(data) {
        const now = Date.now();
        const current = new Set();

        for (const group of data.groups) {
            for (const lane of group.lanes) {
                const box = root.querySelector(`.cs-lane[data-game="${CSS.escape(lane.game)}"]`);
                // 出店するゲームを変えたとき（.env の TICKET_GAMES）は、画面の作りごと変わるので読み込み直す
                if (!box) {
                    location.reload();
                    return;
                }

                const items = lane.numbers.map((value) => {
                    const number = String(value);
                    current.add(number);
                    if (!previous.has(number)) highlightUntil.set(number, now + HIGHLIGHT_MS);

                    const item = document.createElement('li');
                    item.className = 'cs-number';
                    item.dataset.number = number;
                    item.textContent = number;
                    if ((highlightUntil.get(number) ?? 0) > now) item.classList.add('cs-new');
                    return item;
                });

                const list = box.querySelector('.cs-numbers');
                list.replaceChildren(...items);
                list.hidden = items.length === 0;
                box.querySelector('.cs-none').hidden = items.length !== 0;
            }
        }

        // 呼び出しが終わった番号の印は消す
        for (const number of highlightUntil.keys()) {
            if (!current.has(number)) highlightUntil.delete(number);
        }
        previous = current;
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
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) {
                throw new Error(`HTTP ${response.status}`);
            }
            render(await response.json());
            showError('');
        } catch {
            showError('サーバーにつながりません。少し前の番号を表示しています。');
        }
    }

    // 画面を開いたまま、ずっと更新し続ける。裏にあるあいだは止め、戻ったらすぐ更新する
    let timer = setInterval(refresh, interval);
    document.addEventListener('visibilitychange', () => {
        clearInterval(timer);
        if (document.visibilityState === 'visible') {
            refresh();
            timer = setInterval(refresh, interval);
            requestWakeLock();
        }
    });

    // ---- 画面が暗くならないようにする（Safari 16.4 以降・Chrome など。断られたら端末の設定で） ----
    async function requestWakeLock() {
        try {
            await navigator.wakeLock?.request('screen');
        } catch {
            // 電池が少ないときなどは断られる。iPad の「自動ロック：なし」でも防げる
        }
    }
    requestWakeLock();

    // ---- 全画面ボタン（全画面にできる端末だけ出す。全画面のあいだは消す） ----
    // iPadOS 16.3 までの Safari は webkit の名前でしか使えないので、両方を見る
    const button = document.getElementById('cs-fullscreen');
    const enabled = Boolean(document.fullscreenEnabled || document.webkitFullscreenEnabled);
    const standalone = matchMedia('(display-mode: fullscreen), (display-mode: standalone)').matches || navigator.standalone === true;
    if (enabled && !standalone) {
        const element = () => document.fullscreenElement || document.webkitFullscreenElement || null;
        const update = () => {
            button.hidden = element() !== null;
        };
        button.addEventListener('click', () => {
            const el = document.documentElement;
            try {
                const result = el.requestFullscreen ? el.requestFullscreen() : el.webkitRequestFullscreen?.();
                result?.catch?.(() => {});
            } catch {
                // 全画面にできなかったときは、そのまま表示を続ける
            }
        });
        document.addEventListener('fullscreenchange', update);
        document.addEventListener('webkitfullscreenchange', update);
        update();
    }
}
