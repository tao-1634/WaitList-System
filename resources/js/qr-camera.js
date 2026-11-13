// カメラでQRコードを読む部品。入店照合とスコア入力の両方で使う。
// カメラは、HTTPSか localhost のページでだけ使える（ブラウザの決まり）。

/**
 * @param {object} options
 * @param {HTMLVideoElement} options.video カメラの映像を出す <video>
 * @param {(text: string) => void} options.onCode QRを読めたときに呼ばれる（同じQRで何度も呼ばれる）
 * @param {() => boolean} [options.isBusy] true を返すあいだは読み取りを休む
 */
export function createQrCamera({ video, onCode, isBusy = () => false }) {
    let stream = null;
    let jsQR = null;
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

        /** カメラを起動する。許可されなかったときなどは例外を投げる。 */
        async start() {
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
    };
}
