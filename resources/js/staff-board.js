// 店舗画面の待機列。数秒おきに最新のHTMLを取ってきて、中身を差し替える。

import { tick } from './clock';

const board = document.getElementById('board');

if (board) {
    const url = board.dataset.url;
    const interval = Number(board.dataset.interval) * 1000;

    // 「台を変える」の選択肢を選んでいる途中に中身を差し替えると、選んだ台が元に戻ってしまう。
    // 選択肢を開いている（フォーカスがある）あいだと、選び直してから少しのあいだは、差し替えを待つ。
    const EDIT_GRACE_MS = 15000;
    let editedAt = 0;

    board.addEventListener('change', (event) => {
        if (event.target instanceof HTMLSelectElement) editedAt = Date.now();
    });

    function isEditing() {
        const active = document.activeElement;
        if (active instanceof HTMLSelectElement && board.contains(active)) return true;
        return Date.now() - editedAt < EDIT_GRACE_MS;
    }

    async function refresh() {
        if (document.hidden || isEditing()) return;

        try {
            const response = await fetch(url, {
                headers: { Accept: 'text/html' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                if (response.status === 401 || response.status === 419) location.reload();
                return;
            }

            // ログインが切れると、ログイン画面に移されて（リダイレクト）、ログイン画面のHTMLが返ってくる。
            // そのまま差し替えると、店舗画面の中にログイン画面が入ってしまうので、ページごと読み直してログイン画面を出す
            if (response.redirected) {
                location.reload();
                return;
            }

            board.innerHTML = await response.text();
            // 差し替えた直後に、経過時間の表示をすぐ埋める（空欄が一瞬見えるのを防ぐ）
            tick();
        } catch {
            // 一時的な通信エラーは無視して、次の回でやり直す
        }
    }

    // ボタンの二度押し対策。
    // 同じフォームが続けて2回送られると、「呼び出す」なら2組を呼び出してしまう。
    // 1回送ったフォームには印を付けて、2回目は止める（画面が更新されるとフォームごと入れ替わるので、印も消える）。
    board.addEventListener('submit', (event) => {
        // 確認ダイアログで「キャンセル」を押したときは、送られていないので印を付けない
        if (event.defaultPrevented) return;

        if (event.target.dataset.sent) {
            event.preventDefault();
            return;
        }
        event.target.dataset.sent = '1';
    });

    setInterval(refresh, interval);
    document.addEventListener('visibilitychange', refresh);
}
