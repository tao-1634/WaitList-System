// 入店照合の結果の音。staff-scan.js から使う。
//   成功（入店できた）… public/sounds/scan-success.mp3（効果音ラボ「決定ボタンを押す5」）
//   満台（到着だけ記録）… 「ポン・ポン」（Web Audio で作る同じ高さの2音。成功・失敗と聞き分けられるように）
//   失敗（照合できなかった）… public/sounds/scan-error.mp3（効果音ラボ「警告音1」）
//
// 音源：効果音ラボ https://soundeffect-lab.info/ （商用利用可・クレジット任意。アプリの操作音としての組み込みは
// 再配布に当たらない、と同サイトの規約・FAQにある。音源だけを取り出して配るのは禁止）
//
// 鳴らすのは Web Audio API（ブラウザの中で音を扱う機能）。<audio> より遅れが少なく、iPhone でも何度でも続けて鳴らせる。
// mp3 を読み込めなかったとき（通信が切れた、など）は、Web Audio で作った代わりの音を鳴らす。
//
// iPhone・iPad の Safari（と Chrome）は、画面に一度も触れていないページからは音を出させない（自動再生の制限）。
// そのため、どこかをタップしたとき・キー（QRリーダーの入力も含む）が押されたときに音を使えるようにする。
// まだ使えないあいだは、ボタンに「タップして音をオン」と出す。押すと確かめのために成功の音を1回鳴らす。
// 音が出ているときにボタンを押すと、音を消す（消したことは端末が覚える）。

const MUTE_KEY = 'scan-sound-muted';

/** 結果ごとの音のファイル。ここにないもの（満台）は、Web Audio で作った音 */
const FILES = {
    entered: '/sounds/scan-success.mp3',
    error: '/sounds/scan-error.mp3',
};

export function setupScanSound(button) {
    const AudioContextClass = window.AudioContext || window.webkitAudioContext;
    if (!AudioContextClass) {
        button?.remove();
        return { play() {} };
    }

    let context = null;
    let muted = readMuted();

    // 音のファイルは、画面を開いたらすぐ取りに行っておく（照合のときに待たないため）。
    // 音にする（decode）のは、音を使えるようになってから（AudioContext が要るため）。
    const fileData = Object.fromEntries(
        Object.entries(FILES).map(([state, url]) => [
            state,
            fetch(url)
                .then((response) => (response.ok ? response.arrayBuffer() : null))
                .catch(() => null),
        ]),
    );
    /** 音にしたもの（AudioBuffer）。読み込めなかったら null のまま */
    const buffers = {};
    let loading = null;

    /** decodeAudioData の、古い Safari（Promise を返さない）でも動く形 */
    function decode(data) {
        return new Promise((resolve, reject) => {
            const result = context.decodeAudioData(data, resolve, reject);
            result?.then?.(resolve, reject);
        });
    }

    /** 音のファイルを音にする（1回だけ）。失敗したものは代わりの音になる */
    function loadBuffers() {
        loading ??= Promise.all(
            Object.entries(fileData).map(async ([state, data]) => {
                try {
                    const bytes = await data;
                    if (bytes) buffers[state] = await decode(bytes);
                } catch {
                    // 壊れたファイルなど。代わりの音を使う
                }
            }),
        );
        return loading;
    }

    function readMuted() {
        try {
            return localStorage.getItem(MUTE_KEY) === '1';
        } catch {
            return false; // プライベートブラウズなどで使えないときは、音を出す
        }
    }

    function saveMuted() {
        try {
            localStorage.setItem(MUTE_KEY, muted ? '1' : '0');
        } catch {
            // 覚えられなくても、この画面を開いているあいだは効く
        }
    }

    const running = () => context?.state === 'running';

    function render() {
        if (!button) return;
        const on = running() && !muted;
        button.toggleAttribute('data-on', on);
        button.setAttribute('aria-pressed', String(on));
        // ボタンの中は、絵文字（data-sound-icon）と文字（data-sound-label）。幅のせまい画面では文字を隠せるように分けてある
        const [icon, label] = muted ? ['🔕', '音：オフ'] : on ? ['🔔', '音：オン'] : ['🔇', 'タップして音をオン'];
        const iconEl = button.querySelector('[data-sound-icon]');
        const labelEl = button.querySelector('[data-sound-label]');
        if (iconEl && labelEl) {
            iconEl.textContent = icon;
            labelEl.textContent = label;
        } else {
            button.textContent = `${icon} ${label}`;
        }
        button.setAttribute('aria-label', label);
        button.title = muted ? '押すと音を出します' : on ? '押すと音を消します' : '押すと照合の音が出るようになります';
    }

    /** 画面に触れたとき・キーが押されたときに呼ぶ。音を使えるようにする（作る・止まっていたら戻す） */
    async function unlock() {
        if (!context) {
            // iPhone・iPad で、消音（マナー）モードのときも鳴るようにする（Safari 16.4 以降。それより前は消音モードでは鳴らない）
            if (navigator.audioSession) {
                try {
                    navigator.audioSession.type = 'playback';
                } catch {
                    // 使えない端末では、そのまま
                }
            }
            try {
                context = new AudioContextClass();
            } catch {
                return;
            }
            context.addEventListener('statechange', render);
            loadBuffers();
        }
        if (context.state !== 'running') {
            try {
                await context.resume();
            } catch {
                // 断られたときはボタンが出たままになるので、押してもらう
            }
        }
        render();
    }

    /** 1つの音。type は波の形（sine＝やわらかい、square＝ブザーのような音） */
    function tone(type, frequency, start, length, volume) {
        const oscillator = context.createOscillator();
        const gain = context.createGain();
        oscillator.type = type;
        oscillator.frequency.value = frequency;
        gain.gain.setValueAtTime(0.0001, start);
        gain.gain.exponentialRampToValueAtTime(volume, start + 0.01);
        gain.gain.setValueAtTime(volume, start + length * 0.6);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + length);
        oscillator.connect(gain).connect(context.destination);
        oscillator.start(start);
        oscillator.stop(start + length + 0.05);
    }

    /** 音のファイルを鳴らす */
    function playBuffer(buffer, start) {
        const source = context.createBufferSource();
        source.buffer = buffer;
        source.connect(context.destination);
        source.start(start);
    }

    /** mp3 を読み込めなかったときの、代わりの音（と、満台の音） */
    const sounds = {
        entered(t) {
            tone('sine', 1046.5, t, 0.12, 0.6); // ド
            tone('sine', 1568, t + 0.1, 0.3, 0.6); // ソ（上がる）
        },
        waiting(t) {
            tone('sine', 784, t, 0.15, 0.6);
            tone('sine', 784, t + 0.22, 0.15, 0.6);
        },
        error(t) {
            // square は同じ音量でも大きく聞こえるので、音量を下げる
            tone('square', 196, t, 0.25, 0.25);
            tone('square', 196, t + 0.32, 0.45, 0.25);
        },
    };

    /** 結果の音を鳴らす。state は entered / waiting / error */
    function play(state) {
        // Android などは、失敗のときに端末をふるわせる（iPhone の Safari は対応していないので何も起きない）
        if (state === 'error' && !muted) navigator.vibrate?.([150, 80, 150]);
        if (muted || !running() || !sounds[state]) return;
        try {
            const start = context.currentTime + 0.02;
            if (buffers[state]) {
                playBuffer(buffers[state], start);
            } else {
                sounds[state](start);
            }
        } catch {
            // 音が出せなくても照合の結果の表示は続ける
        }
    }

    // ボタンを押した瞬間の状態を覚えておく。押したとき（pointerdown・keydown）に下の unlock が先に音を使えるようにするので、
    // click の時点で見ると「もう音が出ている」と判断して、オンにしたつもりが消してしまうため。
    let wasOn = null;
    const remember = () => {
        wasOn = running() && !muted;
    };
    button?.addEventListener('pointerdown', remember);
    button?.addEventListener('keydown', remember);

    button?.addEventListener('click', async () => {
        const on = wasOn ?? (running() && !muted);
        wasOn = null;
        if (on) {
            muted = true;
            saveMuted();
            render();
            return;
        }
        muted = false;
        saveMuted();
        await unlock();
        if (context) await loadBuffers(); // 確かめの音が、mp3 の読み込み前の代わりの音にならないように待つ
        play('entered'); // 確かめのために1回鳴らす
    });

    // どこかをタップしたとき・キーが押されたとき（QRリーダーの入力も、キーボードの入力として届く）に、音を使えるようにする。
    // iPad がスリープした・ほかのアプリの音に割り込まれた、などで止まったときも、次に触れたときに戻る。
    for (const type of ['pointerdown', 'touchend', 'keydown']) {
        document.addEventListener(type, unlock, { passive: true });
    }
    // 裏から戻ったとき（止まっていたら、ボタンを「タップして音をオン」に戻す）
    document.addEventListener('visibilitychange', render);

    render();

    return { play };
}
