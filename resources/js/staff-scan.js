// 入店照合の画面。読み取り方法は3つ。
//   1. タブレットやPCのカメラ（HTTPSか localhost のページでだけ使える）
//   2. 専用のQRリーダー（読んだ文字がキーボード入力として入り、最後にEnterが押される）
//   3. 整理番号の手入力
// 2と3は同じ入力欄を使う。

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
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    let busy = false;        // 照合の通信中は、次の読み取りを受け付けない
    let lastCode = null;     // 同じQRを連続で読んでしまうのを防ぐ
    let lastAt = 0;
    let hideTimer = null;

    function show(ok, message, detail = '') {
        result.classList.remove('hidden', 'bg-emerald-600', 'bg-rose-600');
        result.classList.add(ok ? 'bg-emerald-600' : 'bg-rose-600');
        resultMessage.textContent = message;
        resultDetail.textContent = detail;
        result.scrollIntoView({ block: 'start', behavior: 'smooth' });

        clearTimeout(hideTimer);

        if (ok) {
            // 成功したらカメラを止めて、結果を出したままにする。
            // （カメラの映像が動き続けていると、成功したのかどうかがわかりにくいため）
            // 次のお客様を読むときは、もう一度ボタンを押す。
            if (stream) stopCamera();
            cameraButton.textContent = '次のお客様を読み取る';
            // カメラの映像があった場所に、大きく「成功」と出す
            cameraSuccess.classList.remove('hidden');
        } else {
            cameraSuccess.classList.add('hidden');
            // 失敗のときは、すぐ読み直せるようにカメラは動かしたまま。表示は4秒で消す。
            hideTimer = setTimeout(hideResult, 4000);
        }
    }

    function hideResult() {
        clearTimeout(hideTimer);
        result.classList.add('hidden');
        cameraSuccess.classList.add('hidden');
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
            show(response.ok && data.ok === true, data.message ?? '照合できませんでした。', data.detail ?? '');
        } catch {
            show(false, '通信エラーです。もう一度読み取ってください。');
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
    let stream = null;
    let jsQR = null;
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d', { willReadFrequently: true });

    function scanFrame() {
        if (!stream) return;

        if (video.readyState === video.HAVE_ENOUGH_DATA && !busy) {
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            context.drawImage(video, 0, 0, canvas.width, canvas.height);
            const image = context.getImageData(0, 0, canvas.width, canvas.height);
            const code = jsQR(image.data, image.width, image.height, { inversionAttempts: 'dontInvert' });
            if (code?.data) checkIn(code.data);
        }

        requestAnimationFrame(scanFrame);
    }

    async function startCamera() {
        if (!navigator.mediaDevices?.getUserMedia) {
            cameraNote.textContent = 'この環境ではカメラを使えません（HTTPSのページで開いてください）。下の入力欄を使ってください。';
            return;
        }

        // 前のお客様の結果を消してから、次の読み取りを始める
        hideResult();

        try {
            // QRを読むライブラリは、カメラを使うときにだけ読み込む
            jsQR ??= (await import('jsqr')).default;
            stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'environment' }, // 背面カメラを優先
                audio: false,
            });
            video.srcObject = stream;
            await video.play();
            video.classList.remove('hidden');
            cameraButton.textContent = 'カメラを止める';
            cameraNote.textContent = '会員証QRをカメラにかざしてください。';
            requestAnimationFrame(scanFrame);
        } catch {
            stream = null;
            cameraNote.textContent = 'カメラを起動できませんでした。ブラウザでカメラを許可するか、下の入力欄を使ってください。';
        }
    }

    function stopCamera() {
        stream?.getTracks().forEach((track) => track.stop());
        stream = null;
        video.srcObject = null;
        video.classList.add('hidden');
        cameraButton.textContent = 'カメラで読み取る';
        cameraNote.textContent = '';
        input.focus();
    }

    cameraButton.addEventListener('click', () => (stream ? stopCamera() : startCamera()));
}
