// 参加者のダッシュボード。
// 数秒おきにサーバーへ最新の状態を聞きに行く（ポーリング）。
// 常時接続（WebSocket）が使えないレンタルサーバーでも動く方式。

const root = document.getElementById('dashboard');

// 同行者が変わって読み直すときに、見ていた状態を覚えておく場所の名前（下の関数で使う）。
// 下の if の中ですぐ使うので、ここ（ファイルの先頭）で決めておく。
const STORAGE_KEY = 'dashboard:companions-changed';

if (root) {
    const url = root.dataset.statusUrl;
    const interval = Number(root.dataset.interval) * 1000;
    // ページを表示した時点の、整理券の状態の目印（例：「12:reserved,15:entering」。整理券がなければ空文字）。
    // ダーツとミニゲームの整理券を同時に持てるので、全部の整理券をまとめた文字列になっている（TicketWatch::stateKey）
    const current = root.dataset.state;
    // ページを表示した時点のグループの顔ぶれ。マイページにだけある（ランキングのページなどでは undefined）
    const members = root.dataset.members;

    restoreAfterCompanionsChanged();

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

            // どれかの整理券の状態が変わったら（呼び出された・不在になった など）、ページごと読み直す
            if ((data.state ?? '') !== current) {
                location.reload();
                return;
            }

            // 同行者が参加した・抜けた、代表者が変わった、などのときは、ページごと読み直す
            if (members !== undefined && (data.members ?? '') !== members) {
                rememberBeforeReload();
                location.reload();
                return;
            }

            // 待ち組数は、整理券ごとに書き換える（data-waiting-ahead に整理番号が入っている）
            for (const ticket of data.tickets ?? []) {
                const waiting = document.querySelector(`[data-waiting-ahead="${ticket.id}"]`);
                if (waiting && ticket.waiting_ahead !== null) waiting.textContent = ticket.waiting_ahead;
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

// ---- 同行者が変わって読み直したときに、見ていた状態を戻す ----
// 読み直すと、開いていた「同行者用QRコード」が閉じてしまう。
// 2人目・3人目に続けて読んでもらっている最中に閉じると困るので、開いていたら開き直す。
// sessionStorage は、このタブを閉じるまでだけ覚えておける、ブラウザの保存場所。
// プライベートブラウズなどで使えないことがあるので、失敗しても画面は普通に動くようにしている。

function rememberBeforeReload() {
    // 開いていた同行者用QRコード（整理券ごとにある）の id を覚えておく
    const openIds = [...document.querySelectorAll('[data-invite-details]')].filter((d) => d.open).map((d) => d.id);

    try {
        sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ openIds }));
    } catch {
        // 覚えておけなくても、読み直し自体はする
    }
}

function restoreAfterCompanionsChanged() {
    let saved = null;

    try {
        saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? 'null');
        sessionStorage.removeItem(STORAGE_KEY);
    } catch {
        return;
    }

    if (!saved) return;

    // 人数分そろうとQRコード自体がなくなるので、あるときだけ開く
    for (const id of saved.openIds ?? []) {
        const details = document.getElementById(id);
        if (details) details.open = true;
    }

    // 同行者の一覧を数秒だけ目立たせて、変わったことに気づいてもらう。
    // QRコードを開いていた整理券の一覧を優先する（なければ、最初の一覧）
    const opened = (saved.openIds ?? []).map((id) => document.getElementById(id)).find(Boolean);
    const section = opened?.closest('[data-companions]') ?? document.querySelector('[data-companions]');
    if (!section) return;

    section.scrollIntoView({ behavior: 'smooth', block: 'start' });
    section.classList.add('ring-4', 'ring-emerald-400');
    setTimeout(() => section.classList.remove('ring-4', 'ring-emerald-400'), 3000);
}
