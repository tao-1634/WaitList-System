// カメラでQRコードを読む部品。入店照合とスコア入力の両方で使う。
// カメラは、HTTPSか localhost のページでだけ使える（ブラウザの決まり）。
//
// どちらのカメラを使うか:
//   user        … 内側（画面と同じ向き）。タブレットを立てて、お客様に会員証QRをかざしてもらう使い方。これが初期値。
//   environment … 外側（背面）。タブレットを手に持って、お客様のスマホを写す使い方。
// 切り替えた結果は、その端末のブラウザに覚えさせる（localStorage）。次に開いたときも同じカメラで始まる。

const FACING_KEY = 'qr-camera-facing';

function loadFacing() {
    try {
        return localStorage.getItem(FACING_KEY) === 'environment' ? 'environment' : 'user';
    } catch {
        // プライベートブラウズなどで localStorage が使えないとき
        return 'user';
    }
}

function saveFacing(facing) {
    try {
        localStorage.setItem(FACING_KEY, facing);
    } catch {
        // 覚えられなくても、今回の切り替えは有効なので何もしない
    }
}

/**
 * @param {object} options
 * @param {HTMLVideoElement} options.video カメラの映像を出す <video>
 * @param {(text: string) => void} options.onCode QRを読めたときに呼ばれる（同じQRで何度も呼ばれる）
 * @param {() => boolean} [options.isBusy] true を返すあいだは読み取りを休む
 */
export function createQrCamera({ video, onCode, isBusy = () => false }) {
    let stream = null;
    let jsQR = null;
    let facing = loadFacing();
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d', { willReadFrequently: true });

    function scanFrame() {
        if (!stream) return;

        if (video.readyState === video.HAVE_ENOUGH_DATA && !isBusy()) {
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            context.drawImage(video, 0, 0, canvas.width, canvas.height);
            const image = context.getImageData(0, 0, canvas.width, canvas.height);
            const code = jsQR(image.data, image.width, image.height, { inversionAttempts: 'dontInvert' });
            if (code?.data) onCode(code.data);
        }

        requestAnimationFrame(scanFrame);
    }

    return {
        /** この環境でカメラを使えるか */
        get supported() {
            return Boolean(navigator.mediaDevices?.getUserMedia);
        },

        /** いまカメラが動いているか */
        get active() {
            return stream !== null;
        },

        /** いま選んでいるカメラの向き（'user' = 内側、'environment' = 外側） */
        get facing() {
            return facing;
        },

        /** カメラを起動する。許可されなかったときなどは例外を投げる。 */
        async start() {
            try {
                // QRを読むライブラリは、カメラを使うときにだけ読み込む
                jsQR ??= (await import('jsqr')).default;
                stream = await navigator.mediaDevices.getUserMedia({
                    // 「できればこの向きで」という指定。その向きのカメラがない端末（PCなど）では、あるカメラが使われる。
                    video: { facingMode: facing },
                    audio: false,
                });

                // 内側カメラの映像は、鏡のように左右を反転して見せる（かざしたスマホを動かす向きと、映像の動く向きが合う）。
                // 反転するのは見た目だけ。QRの読み取りは反転前の映像で行うので、影響しない。
                const actual = stream.getVideoTracks()[0]?.getSettings().facingMode;
                video.classList.toggle('-scale-x-100', actual !== 'environment');

                video.srcObject = stream;
                await video.play();
                video.classList.remove('hidden');
                requestAnimationFrame(scanFrame);
            } catch (error) {
                this.stop();
                throw error;
            }
        },

        stop() {
            stream?.getTracks().forEach((track) => track.stop());
            stream = null;
            video.srcObject = null;
            video.classList.add('hidden');
        },

        /** 内側と外側を切り替える。カメラが動いていたら、新しい向きで起動し直す。 */
        async switchFacing() {
            facing = facing === 'user' ? 'environment' : 'user';
            saveFacing(facing);

            if (stream) {
                this.stop();
                await this.start();
            }
        },
    };
}

/** 切り替えボタンに出す文言（いまと反対の向きを案内する） */
export function switchLabel(facing) {
    return facing === 'user' ? '外側のカメラに切り替える' : '内側のカメラに切り替える';
}
