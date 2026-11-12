// 参加者のダッシュボード。
// 数秒おきにサーバーへ最新の状態を聞きに行く（ポーリング）。
// 常時接続（WebSocket）が使えないレンタルサーバーでも動く方式。

const root = document.getElementById('dashboard');

if (root) {
    const url = root.dataset.statusUrl;
    const interval = Number(root.dataset.interval) * 1000;
    const current = root.dataset.status; // ページを表示した時点のステータス（なければ空文字）
    const waiting = document.getElementById('waiting-ahead');

    async function poll() {
        // 画面を見ていないあいだは通信しない（電池と通信量の節約）
        if (document.hidden) return;

        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            // ログインが切れたときなど。ページを読み直して、ログイン画面に移動させる。
            if (!response.ok) {
                if (response.status === 401 || response.status === 419) location.reload();
                return;
            }

            const data = await response.json();

            // ステータスが変わったら（呼び出された・不在になった など）、ページごと読み直す
            if ((data.status ?? '') !== current) {
                location.reload();
                return;
            }

            if (waiting && data.waiting_ahead !== null) {
                waiting.textContent = data.waiting_ahead;
            }
        } catch {
            // 一時的な通信エラーは無視して、次の回でやり直す
        }
    }

    setInterval(poll, interval);
    document.addEventListener('visibilitychange', poll);

    // カウントダウンが0になったら、少し待ってから読み直す（サーバー側で不在に変わる）
    root.addEventListener('deadline:expired', () => setTimeout(() => location.reload(), 1500));
}
