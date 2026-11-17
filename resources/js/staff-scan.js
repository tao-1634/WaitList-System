// 入店照合の画面。読み取り方法は3つ。
//   1. タブレットやPCのカメラ（HTTPSか localhost のページでだけ使える）
//   2. 専用のQRリーダー（読んだ文字がキーボード入力として入り、最後にEnterが押される）
//   3. 整理番号の手入力
// 2と3は同じ入力欄を使う。

import { createQrCamera } from './qr-camera';

const root = document.getElementById('scanner');

if (root) {
    const form = root.querySelector('form');
    const input = root.querySelector('input[name="code"]');
    const result = document.getElementById('scan-result');
    const resultMessage = document.getElementById('scan-result-message');
    const resultDetail = document.getElementById('scan-result-detail');
    const video = root.querySelector('video');
    const cameraButton = document.getElementById('camera-toggle');
    const cameraNote = document.getElementById('camera-note');
    const cameraSuccess = document.getElementById('camera-success');
    const cameraWaiting = document.getElementById('camera-waiting');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    let busy = false;        // 照合の通信中は、次の読み取りを受け付けない
    let lastCode = null;     // 同じQRを連続で読んでしまうのを防ぐ
    let lastAt = 0;
    let hideTimer = null;

    // 結果ごとの色。entered = 入店した、waiting = 満台なので到着だけ記録した、error = 照合できなかった
    const colors = { entered: 'bg-emerald-600', waiting: 'bg-amber-700', error: 'bg-rose-600' };

    function show(state, message, detail = '') {
        result.classList.remove('hidden', ...Object.values(colors));
        result.classList.add(colors[state]);
        resultMessage.textContent = message;
        resultDetail.textContent = detail;
        result.scrollIntoView({ block: 'start', behavior: 'smooth' });

        clearTimeout(hideTimer);
        cameraSuccess.classList.add('hidden');
        cameraWaiting.classList.add('hidden');

        if (state === 'error') {
            // 失敗のときは、すぐ読み直せるようにカメラは動かしたまま。表示は4秒で消す。
            hideTimer = setTimeout(hideResult, 4000);
            return;
        }

        // 照合できたらカメラを止めて、結果を出したままにする。
        // （カメラの映像が動き続けていると、照合できたのかどうかがわかりにくいため）
        // 次のお客様を読むときは、もう一度ボタンを押す。
        if (camera.active) stopCamera();
        cameraButton.textContent = '次のお客様を読み取る';
        // カメラの映像があった場所に、大きく「成功」か「満台」と出す
        (state === 'entered' ? cameraSuccess : cameraWaiting).classList.remove('hidden');
    }

    function hideResult() {
        clearTimeout(hideTimer);
        result.classList.add('hidden');
        cameraSuccess.classList.add('hidden');
        cameraWaiting.classList.add('hidden');
    }

    async function checkIn(code) {
        code = code.trim();
        if (!code || busy) return;

        // カメラは同じQRを1秒に何度も読むので、同じ内容は4秒間無視する
        if (code === lastCode && Date.now() - lastAt < 4000) return;
        lastCode = code;
        lastAt = Date.now();

        busy = true;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                credentials: 'same-origin',
                body: JSON.stringify({ code }),
            });

            if (response.status === 401 || response.status === 419) {
                location.reload();
                return;
            }

            const data = await response.json();
            const ok = response.ok && data.ok === true;
            // 満台のときは、入店ではなく「到着の記録」になる（data.result が waiting）
            const state = ok ? (data.result === 'waiting' ? 'waiting' : 'entered') : 'error';
            show(state, data.message ?? '照合できませんでした。', data.detail ?? '');
        } catch {
            show('error', '通信エラーです。もう一度読み取ってください。');
        } finally {
            busy = false;
            input.value = '';
            input.focus();
        }
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        checkIn(input.value);
    });

    // ---- カメラ ----
    const camera = createQrCamera({ video, onCode: checkIn, isBusy: () => busy });

    async function startCamera() {
        if (!camera.supported) {
            cameraNote.textContent = 'この環境ではカメラを使えません（HTTPSのページで開いてください）。下の入力欄を使ってください。';
            return;
        }

        // 前のお客様の結果を消してから、次の読み取りを始める
        hideResult();

        try {
            await camera.start();
            cameraButton.textContent = 'カメラを止める';
            cameraNote.textContent = '会員証QRをカメラにかざしてください。';
        } catch {
            cameraNote.textContent = 'カメラを起動できませんでした。ブラウザでカメラを許可するか、下の入力欄を使ってください。';
        }
    }

    function stopCamera() {
        camera.stop();
        cameraButton.textContent = 'カメラで読み取る';
        cameraNote.textContent = '';
        input.focus();
    }

    cameraButton.addEventListener('click', () => (camera.active ? stopCamera() : startCamera()));
}
