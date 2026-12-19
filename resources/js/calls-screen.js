// 店の外のiPadに映す、呼び出し中の番号だけの画面（/calls）。
//
//   - data-interval 秒おきに、いま呼び出し中の番号（JSON）を取りに行って、ゲームごとの番号を作り直す
//   - 前の表示になかった番号（新しく呼んだ番号）を、しばらく光らせて、「ピンポーン」と鳴らす
//   - 音は「タップして音をオン」を押してから。iPad の Safari などは、画面を1回触らないと音を出せない（自動再生の制限）
//     音は public/sounds/call-chime.mp3（チャイム）。読み込めなかったときだけ、Web Audio API で作ったピンポーンを鳴らす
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
    const interval = Math.max(2, Number(root.dataset.interval) || 3) * 1000;

    /** 番号ごとの、光らせ終わる時刻（最初に表示した番号は光らせない） */
    const highlightUntil = new Map();
    /** 前に表示した番号（最初はサーバーが作った表示） */
    let previous = new Set([...root.querySelectorAll('.cs-number')].map((el) => el.dataset.number));

    function render(data) {
        const now = Date.now();
        const current = new Set();
        let added = 0;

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
                    if (!previous.has(number)) {
                        highlightUntil.set(number, now + HIGHLIGHT_MS);
                        added++;
                    }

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
        if (added > 0) sound.chime();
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

    // ---- 音（新しい番号が出たときの「ピンポーン」） ----
    const sound = setupSound(document.getElementById('cs-sound'));

    // 画面を開いたまま、ずっと更新し続ける。裏にあるあいだは止め、戻ったらすぐ更新する
    let timer = setInterval(refresh, interval);
    document.addEventListener('visibilitychange', () => {
        clearInterval(timer);
        if (document.visibilityState === 'visible') {
            refresh();
            timer = setInterval(refresh, interval);
            requestWakeLock();
            sound.resume();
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

/**
 * 呼び出しの音。ボタンを押すと音が出せるようになり（確かめのために1回鳴らす）、ボタンは「音：オン」の表示に変わる。
 * iPad がスリープした・ほかの音に割り込まれたなどで音が止まったら、ボタンをもう一度出す（押すと戻る）。
 */
function setupSound(button) {
    const AudioContextClass = window.AudioContext || window.webkitAudioContext;
    if (!button || !AudioContextClass) {
        button?.remove();
        return { chime() {}, resume() {} };
    }

    let context = null;
    // チャイムのmp3。ページを開いたらすぐ読み込んでおき（ファイルの中身）、音をオンにしたときに音の形に直す
    const file = button.dataset.src
        ? fetch(button.dataset.src).then((response) => (response.ok ? response.arrayBuffer() : null)).catch(() => null)
        : Promise.resolve(null);
    let buffer = null;

    async function loadBuffer() {
        if (buffer || !context) return;
        const data = await file;
        if (!data) return;
        try {
            // 古い Safari は Promise を返さないので、コールバックでも受け取る。同じデータは1回しか直せないので slice で写す
            buffer = await new Promise((resolve, reject) => {
                const result = context.decodeAudioData(data.slice(0), resolve, reject);
                result?.then?.(resolve, reject);
            });
        } catch {
            buffer = null; // 直せないときは、作った音で鳴らす
        }
    }

    function render() {
        const on = context?.state === 'running';
        button.toggleAttribute('data-on', on);
        button.setAttribute('aria-pressed', String(on));
        button.textContent = on ? '🔔 音：オン' : context ? '🔕 音が止まりました（タップでオン）' : '🔔 タップして音をオン';
    }

    /** 1つの音（ふわっと始まって、だんだん消える） */
    function tone(frequency, start, length) {
        const oscillator = context.createOscillator();
        const gain = context.createGain();
        oscillator.type = 'sine';
        oscillator.frequency.value = frequency;
        gain.gain.setValueAtTime(0.0001, start);
        gain.gain.exponentialRampToValueAtTime(0.9, start + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + length);
        oscillator.connect(gain).connect(context.destination);
        oscillator.start(start);
        oscillator.stop(start + length + 0.05);
    }

    function chime() {
        if (context?.state !== 'running') return;
        if (buffer) {
            const source = context.createBufferSource();
            source.buffer = buffer;
            source.connect(context.destination);
            source.start();
            return;
        }
        const t = context.currentTime + 0.05;
        // 「ピン・ポーン」を2回（外はにぎやかなので、1回だと聞き逃しやすい）
        for (const offset of [0, 1.4]) {
            tone(880, t + offset, 0.5);
            tone(698.5, t + offset + 0.45, 0.9);
        }
    }

    async function resume() {
        if (!context || context.state === 'running') return;
        try {
            await context.resume();
        } catch {
            // 画面に触れていないときは断られる。ボタンが出たままになるので、押してもらう
        }
        render();
    }

    button.addEventListener('click', async () => {
        if (!context) {
            // iPhone・iPad で、消音（マナー）モードのときも鳴るようにする（Safari 16.4 以降）
            if (navigator.audioSession) navigator.audioSession.type = 'playback';
            context = new AudioContextClass();
            context.addEventListener('statechange', render);
        }
        await resume();
        await loadBuffer();
        chime();
    });
    // どこかをタップしたときも、止まっていた音を戻す
    document.addEventListener('pointerdown', resume);
    render();

    return { chime, resume };
}
