// スキャン専用の画面（/staff/scan/full）の「全画面」ボタン。
//
// ブラウザのタブやアドレスバーを消して、カメラの映像を画面いっぱいに出すためのもの。
// 端末によって、できることが違う。
//   - Android・PC・iPad … Fullscreen API（element.requestFullscreen）で全画面にできる。ボタンで切り替える
//   - iPhone           … Safari に「ページを全画面にする機能」がない（動画だけ）。
//                         代わりに「ホーム画面に追加」して、そのアイコンから開くとアドレスバーなしで開ける。
//                         ボタンを押すと、そのやり方をポップアップで案内する
//   - ホーム画面から開いたとき（display-mode が fullscreen）… もうブラウザの帯がないので、ボタンは出さない
//
// 全画面は、ボタンを押したとき（ユーザーの操作）でないと始められない（ブラウザの決まり）。
// また、ページを移ると（戻るボタン・再読み込みなど）全画面は終わる。

/** iPhone・iPad か（iPadOS 13以降の iPad は、Mac と同じ名前を名乗るので、タッチの有無で見分ける） */
function isAppleMobile() {
    return /iPhone|iPad|iPod/.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
}

/** ホーム画面のアイコンから開いているか */
function displayMode() {
    if (matchMedia('(display-mode: fullscreen)').matches) return 'fullscreen';
    if (matchMedia('(display-mode: standalone)').matches || navigator.standalone === true) return 'standalone';
    return 'browser';
}

// Fullscreen API。古い Safari（iPadOS 16.3 まで）は webkit の名前でしか使えないので、両方を見る。
const api = {
    get enabled() {
        return Boolean(document.fullscreenEnabled || document.webkitFullscreenEnabled);
    },
    get element() {
        return document.fullscreenElement || document.webkitFullscreenElement || null;
    },
    async request(el) {
        if (el.requestFullscreen) return el.requestFullscreen({ navigationUI: 'hide' });
        if (el.webkitRequestFullscreen) return el.webkitRequestFullscreen();
        throw new Error('Fullscreen API is not supported');
    },
    async exit() {
        if (document.exitFullscreen) return document.exitFullscreen();
        if (document.webkitExitFullscreen) return document.webkitExitFullscreen();
    },
};

// ボタンの絵（SVGの <path> の d 属性）。外向きの矢印＝全画面にする、内向きの矢印＝やめる
const ICON_ENTER = 'M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5';
const ICON_EXIT = 'M9 4v5H4M20 9h-5V4M15 20v-5h5M4 15h5v5';

export function setupScanFullscreen() {
    const button = document.getElementById('fullscreen-toggle');
    const icon = document.getElementById('fullscreen-toggle-icon');
    const help = document.getElementById('fullscreen-help');
    if (!button || !icon || !help) return;

    const mode = displayMode();
    // ホーム画面から全画面で開いている。または、ホーム画面から開いていて Fullscreen API もない（iPhone）。
    // どちらも、もう消せるブラウザの帯がないので、ボタンは出さない。
    if (mode === 'fullscreen' || (mode === 'standalone' && !api.enabled)) return;

    // 案内のポップアップは、端末に合わせた手順だけ出す
    const platform = isAppleMobile() ? 'ios' : 'other';
    help.querySelectorAll('[data-platform]').forEach((el) => {
        el.hidden = el.dataset.platform !== platform;
    });
    // 「全画面にできなかった」ときだけ出す一文
    const failedNote = document.getElementById('fullscreen-help-failed');

    function render() {
        const on = api.element !== null;
        icon.setAttribute('d', on ? ICON_EXIT : ICON_ENTER);
        const label = on ? '全画面をやめる' : '全画面にする';
        button.setAttribute('aria-label', label);
        button.title = label;
        button.setAttribute('aria-pressed', String(on));
    }

    function showHelp(failed) {
        failedNote.hidden = !failed;
        if (!help.open) help.showModal();
    }

    button.addEventListener('click', async () => {
        if (!api.enabled) {
            showHelp(false);
            return;
        }
        try {
            if (api.element) {
                await api.exit();
            } else {
                // ページ全体（<html>）を全画面にする。照合結果のポップアップ（<dialog>）も、そのまま上に出る
                await api.request(document.documentElement);
            }
        } catch {
            // 端末やブラウザの設定で断られたとき
            showHelp(true);
        }
        render();
    });

    document.getElementById('fullscreen-help-close').addEventListener('click', () => help.close());
    document.addEventListener('fullscreenchange', render);
    document.addEventListener('webkitfullscreenchange', render);

    render();
    button.classList.replace('hidden', 'grid');
}
