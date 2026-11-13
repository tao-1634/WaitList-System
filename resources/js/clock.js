// カウントダウンと経過時間の表示。
//
//   <span data-deadline="期限のUNIX時刻(ミリ秒)"></span>  → 「あと12分34秒」
//   <span data-since="開始のUNIX時刻(ミリ秒)"></span>     → 「05:10」
//
// スマホの時計がずれていても正しく出るように、サーバーの時刻との差を足して計算する。

const serverNow = Number(document.querySelector('meta[name="server-now"]')?.content);
const offset = Number.isFinite(serverNow) && serverNow > 0 ? serverNow - Date.now() : 0;

export function now() {
    return Date.now() + offset;
}

const pad = (n) => String(n).padStart(2, '0');

export function tick() {
    document.querySelectorAll('[data-deadline]').forEach((el) => {
        const remaining = Math.max(0, Math.floor((Number(el.dataset.deadline) - now()) / 1000));
        el.textContent = `あと${Math.floor(remaining / 60)}分${pad(remaining % 60)}秒`;

        if (remaining === 0 && !el.dataset.expired) {
            el.dataset.expired = '1';
            // 期限が来たことを、ページ側（dashboard.js）に知らせる
            el.dispatchEvent(new CustomEvent('deadline:expired', { bubbles: true }));
        }
    });

    document.querySelectorAll('[data-since]').forEach((el) => {
        const elapsed = Math.max(0, Math.floor((now() - Number(el.dataset.since)) / 1000));
        const hours = Math.floor(elapsed / 3600);
        const rest = `${pad(Math.floor((elapsed % 3600) / 60))}:${pad(elapsed % 60)}`;
        // 1時間を超えたら「1:05:10」のように時間も出す
        el.textContent = hours > 0 ? `${hours}:${rest}` : rest;
    });
}

tick();
setInterval(tick, 1000);
