// 店舗画面の待機列。数秒おきに最新のHTMLを取ってきて、中身を差し替える。

import { tick } from './clock';

const board = document.getElementById('board');

if (board) {
    const url = board.dataset.url;
    const interval = Number(board.dataset.interval) * 1000;

    async function refresh() {
        if (document.hidden) return;

        try {
            const response = await fetch(url, {
                headers: { Accept: 'text/html' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                if (response.status === 401 || response.status === 419) location.reload();
                return;
            }

            board.innerHTML = await response.text();
            // 差し替えた直後に、経過時間の表示をすぐ埋める（空欄が一瞬見えるのを防ぐ）
            tick();
        } catch {
            // 一時的な通信エラーは無視して、次の回でやり直す
        }
    }

    setInterval(refresh, interval);
    document.addEventListener('visibilitychange', refresh);
}
