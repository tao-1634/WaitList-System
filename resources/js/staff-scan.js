// 入店照合の画面。読み取り方法は3つ。
//   1. タブレットやPCのカメラ（HTTPSか localhost のページでだけ使える）
//   2. 専用のQRリーダー（読んだ文字がキーボード入力として入り、最後にEnterが押される）
//   3. 整理番号の手入力
// 2と3は同じ入力欄を使う。
//
// 照合の結果は、画面の中央にポップアップ（<dialog>）で出し、成功・満台・失敗で別々の音を鳴らす（scan-sound.js）。
//
// 画面は2つある（どちらもこのファイルが動かす）。
//   /staff/scan      … ふつうの入店照合の画面。カメラはボタンを押したときに起動する
//   /staff/scan/full … スキャンのためだけの画面（data-fullscreen）。カメラを画面いっぱいに出し、開いたらすぐ起動する

import { createQrCamera, switchLabel } from './qr-camera';
import { setupScanFullscreen } from './scan-fullscreen';
import { setupScanSound } from './scan-sound';

const root = document.getElementById('scanner');

if (root) {
    const form = root.querySelector('form');
    const input = root.querySelector('input[name="code"]');
    const video = root.querySelector('video');
    const cameraButton = document.getElementById('camera-toggle');
    const switchButton = document.getElementById('camera-switch');
    const cameraNote = document.getElementById('camera-note');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    // スキャン専用の画面か
    const fullscreen = 'fullscreen' in root.dataset;
    const cameraGuide = document.getElementById('camera-guide');
    const cameraStart = document.getElementById('camera-start');

    const dialog = document.getElementById('scan-dialog');
    const dialogIcon = document.getElementById('scan-dialog-icon');
    const dialogTitle = document.getElementById('scan-dialog-title');
    const dialogMessage = document.getElementById('scan-dialog-message');
    const dialogDetail = document.getElementById('scan-dialog-detail');
    const dialogClose = document.getElementById('scan-dialog-close');
    const dialogCheckout = document.getElementById('scan-dialog-checkout');
    const sound = setupScanSound(document.getElementById('scan-sound'));

    // 結果ごとの見た目。
    //   entered = 入店した、waiting = 満台なので到着だけ記録した、error = 照合できなかった、
    //   playing = プレイ中のお客様だった（「退店にする」を押せる）、left = 退店にした
    // icon は、SVGの線の形（<path> の d 属性）。
    const styles = {
        entered: { color: 'bg-emerald-600', title: '成功', icon: 'M4 12.5l5.5 5.5L20 7' },
        waiting: { color: 'bg-amber-700', title: '満台', icon: 'M12 3a9 9 0 1 0 0 18a9 9 0 0 0 0-18zM12 7v5l3 2' },
        error: { color: 'bg-rose-600', title: '失敗', icon: 'M6 6l12 12M18 6L6 18' },
        playing: { color: 'bg-sky-700', title: 'プレイ中', icon: 'M12 3a9 9 0 1 0 0 18a9 9 0 0 0 0-18zM10 8.5l5 3.5l-5 3.5z' },
        left: { color: 'bg-[#24406b]', title: '退店', icon: 'M4 12.5l5.5 5.5L20 7' },
    };
    // 鳴らす音（scan-sound.js にあるのは entered / waiting / error の3つ）
    const sounds = { entered: 'entered', waiting: 'waiting', error: 'error', playing: 'waiting', left: 'entered' };

    /** 失敗のポップアップを、自動で閉じるまでの時間（ミリ秒） */
    const ERROR_AUTO_CLOSE = 4000;
    /**
     * ポップアップを閉じたあと、同じQRを無視する時間（ミリ秒）。かざしたままのスマホを読み直さないため。
     * 照合できたあとは長めにする（読み直すと「呼び出し中ではありません」と出て、失敗したように見えるため）。
     */
    const SAME_CODE_IGNORE = { entered: 10000, waiting: 10000, error: 5000, playing: 5000, left: 10000 };

    let busy = false;        // 照合の通信中は、次の読み取りを受け付けない
    let lastCode = null;     // 同じQRを連続で読んでしまうのを防ぐ
    let ignoreUntil = 0;
    let lastState = 'error'; // 直前の結果（閉じたあとに無視する時間を決めるために覚えておく）
    let closeTimer = null;
    let checkoutUrl = null;  // 「退店にする」で送る先（プレイ中のお客様を読んだときだけ）

    function show(state, message, detail = '', checkout = null) {
        const style = styles[state];
        lastState = state;

        dialog.classList.remove(...Object.values(styles).map((s) => s.color));
        dialog.classList.add(style.color);
        dialogIcon.setAttribute('d', style.icon);
        dialogTitle.textContent = style.title;
        dialogMessage.textContent = message;
        dialogDetail.textContent = detail;

        // 「退店にする」ボタンは、プレイ中のお客様を読んだときだけ出す
        checkoutUrl = checkout;
        dialogCheckout.classList.toggle('hidden', !checkout);
        dialogCheckout.disabled = false;
        dialogClose.textContent = checkout ? '閉じる（退店にしない）' : 'OK';

        clearTimeout(closeTimer);
        if (!dialog.open) dialog.showModal();
        sound.play(sounds[state]);

        // 失敗のときは、すぐ読み直せるように自動で閉じる。
        // 入店できたとき・満台のときは、スタッフが確かめてから「OK」を押すまで出したままにする。
        if (state === 'error') {
            closeTimer = setTimeout(() => dialog.close(), ERROR_AUTO_CLOSE);
        }
    }

    dialogClose.addEventListener('click', () => dialog.close());

    // サーバーへ送る（照合・退店のどちらも）。返事は { status, data }。ログインが切れていたら、ページを読み直す。
    async function post(url, body) {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            credentials: 'same-origin',
            body: JSON.stringify(body),
        });

        if (response.status === 401 || response.status === 419) {
            location.reload();
            return null;
        }

        // サーバーが用意した返事は、200 と 422（理由つき）だけ。
        // それ以外（500 = サーバーの不具合、429 = 短時間に送りすぎ、など）は、
        // 中身が英語や内部の情報のことがあるので、そのまま画面に出さない。
        if (response.status !== 200 && response.status !== 422) {
            return { status: response.status, data: null };
        }

        return { status: response.status, data: await response.json() };
    }

    // 「退店にする」（プレイ中のお客様のQRを読んだとき）
    dialogCheckout.addEventListener('click', async () => {
        if (!checkoutUrl || busy) return;
        busy = true;
        dialogCheckout.disabled = true;
        try {
            const result = await post(checkoutUrl, {});
            if (!result) return;
            if (!result.data) {
                show('error', 'エラーが起きました。店舗画面の「退店」を押してください。');
            } else if (result.status === 200 && result.data.ok === true) {
                show('left', result.data.message, result.data.detail ?? '');
            } else {
                show('error', result.data.message ?? '退店にできませんでした。');
            }
        } catch {
            show('error', '通信エラーです。もう一度読み取るか、店舗画面の「退店」を押してください。');
        } finally {
            busy = false;
        }
    });

    // 閉じたとき（OKボタン・Escキー・自動で閉じる、のどれでもここを通る）
    dialog.addEventListener('close', () => {
        clearTimeout(closeTimer);
        // ここから数秒は、同じQRを読んでも無視する
        ignoreUntil = Date.now() + SAME_CODE_IGNORE[lastState];
        // スキャン専用の画面では、入力欄に移らない（タブレットの画面キーボードが出て、カメラの映像が隠れるため）
        if (!fullscreen) input.focus();
    });

    async function checkIn(code) {
        code = code.trim();
        if (!code || busy || dialog.open) return;

        // カメラは同じQRを1秒に何度も読むので、同じ内容はしばらく無視する
        if (code === lastCode && Date.now() < ignoreUntil) return;
        lastCode = code;
        ignoreUntil = Date.now() + SAME_CODE_IGNORE.error;

        busy = true;
        try {
            const result = await post(form.action, { code });
            if (!result) return;
            if (!result.data) {
                show('error', 'エラーが起きました。もう一度読み取ってください。');
                return;
            }

            const data = result.data;
            const ok = result.status === 200 && data.ok === true;

            // 照合できなかったけれど、プレイ中のお客様だった。その場で退店にできるようにする
            // 入店したばかり（data.checkout.url が null）のときは、ボタンを出さずに理由（note）を出す
            if (!ok && data.checkout) {
                const detail = data.checkout.url
                    ? `${data.message ?? ''} プレイが終わったら「退店にする」を押してください。`.trim()
                    : (data.checkout.note ?? '');
                show('playing', data.checkout.label, detail, data.checkout.url ?? null);
                return;
            }

            // 満台のときは、入店ではなく「到着の記録」になる（data.result が waiting）
            const state = ok ? (data.result === 'waiting' ? 'waiting' : 'entered') : 'error';
            show(state, data.message ?? '照合できませんでした。', data.detail ?? '');
        } catch {
            show('error', '通信エラーです。もう一度読み取ってください。');
        } finally {
            busy = false;
            input.value = '';
        }
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        // 手入力のときは、同じ番号をすぐ入れ直しても照合する
        lastCode = null;
        checkIn(input.value);
    });

    // ---- カメラ ----
    // ポップアップが出ているあいだは、カメラは動かしたまま読み取りだけ休む（閉じたらすぐ次を読める）
    const camera = createQrCamera({ video, onCode: checkIn, isBusy: () => busy || dialog.open });

    function showCameraState() {
        if (fullscreen) {
            // スキャン専用の画面：止めるボタンはない（画面を離れると止まる）。止まっているときだけ「起動する」を出す
            cameraStart.classList.toggle('hidden', camera.active);
            cameraGuide.classList.toggle('hidden', !camera.active);
            cameraGuide.classList.toggle('grid', camera.active);
            cameraNote.textContent = camera.active ? '会員証QRを、枠の中にかざしてください' : '';
        } else {
            cameraButton.textContent = camera.active ? 'カメラを止める' : 'カメラで読み取る';
            cameraNote.textContent = camera.active ? '会員証QRをカメラにかざしてください。' : '';
        }
        switchButton.textContent = switchLabel(camera.facing);
        switchButton.classList.toggle('hidden', !camera.active);
    }

    const cameraError = 'カメラを起動できませんでした。ブラウザでカメラを許可するか、下の入力欄を使ってください。';

    async function startCamera() {
        if (!camera.supported) {
            cameraNote.textContent = 'この環境ではカメラを使えません（HTTPSのページで開いてください）。下の入力欄を使ってください。';
            return;
        }

        try {
            await camera.start();
            showCameraState();
        } catch {
            showCameraState();
            cameraNote.textContent = cameraError;
        }
    }

    function stopCamera() {
        camera.stop();
        showCameraState();
        if (!fullscreen) input.focus();
    }

    cameraButton.addEventListener('click', () => (camera.active ? stopCamera() : startCamera()));

    switchButton.addEventListener('click', async () => {
        try {
            await camera.switchFacing();
            showCameraState();
        } catch {
            showCameraState();
            cameraNote.textContent = cameraError;
        }
    });

    // スキャン専用の画面は、開いたらすぐカメラを起動する
    // （初めて開いたときは、ブラウザがカメラの許可を聞く。許可されなければ「カメラを起動する」ボタンを出す）
    if (fullscreen) startCamera();

    // スキャン専用の画面の「全画面」ボタン（ブラウザのタブやアドレスバーを消す）
    if (fullscreen) setupScanFullscreen();
}
