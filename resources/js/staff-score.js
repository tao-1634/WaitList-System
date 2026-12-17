// スコア入力の画面の「プレイした人」。選び方は2つだけ（手で名前を打つことはできない）。
//   1. ダーツをプレイ中の人のボタンを押す（もう一度押すと外れる）
//   2. 会員証QRをカメラで読み取る
// 同じ台で一緒に投げた人は、続けて選ぶとまとめて記録できる。
// 選んだ人ごとに「ラウンド数」「残りの点数」の行を作り、players[0][id] / [rounds] / [remaining_points] … の形でフォームで送る。
//
// 盤タップ入力（staff-dart-pad.js）には、選んでいる人の一覧が変わるたびに
// フォームの 'score-players-change' イベントで知らせる（detail.players = [{ id, nickname, rounds, remaining, row }]、外した人は detail.removed）。

import { createQrCamera, switchLabel } from './qr-camera';

const root = document.getElementById('score-player');

if (root) {
    const form = root.closest('form');
    const rowsBox = document.getElementById('score-rows');
    const rowsEmpty = document.getElementById('score-rows-empty');
    const rowTemplate = document.getElementById('score-row-template');
    const roundsAllBox = document.getElementById('score-rounds-all');
    const roundsAll = document.getElementById('rounds-all');
    const submitButton = form.querySelector('[data-submit-label]');
    const video = root.querySelector('video');
    const cameraButton = document.getElementById('player-camera');
    const switchButton = document.getElementById('player-camera-switch');
    const note = document.getElementById('player-note');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    // まとめて記録できる人数（サーバーの MAX_PLAYERS と同じ）
    const MAX_PLAYERS = 8;

    let busy = false; // QRの問い合わせ中は、次の読み取りを受け付けない
    let nextIndex = 0; // players[◯] の番号。外した人の番号は使い回さない（サーバーは順番どおりに読むだけ）

    const camera = createQrCamera({ video, onCode: lookup, isBusy: () => busy });

    function setNote(text, isError = false) {
        note.textContent = text;
        note.classList.toggle('text-rose-700', isError);
        note.classList.toggle('font-bold', isError);
    }

    // ボタンの文言と、切り替えボタンを出すかどうかを、カメラの状態に合わせる
    function showCameraState() {
        cameraButton.textContent = camera.active ? 'カメラを止める' : '会員証QRを読み取る';
        switchButton.textContent = switchLabel(camera.facing);
        switchButton.classList.toggle('hidden', !camera.active);
    }

    function stopCamera() {
        camera.stop();
        showCameraState();
    }

    function rows() {
        return [...rowsBox.querySelectorAll('[data-row]')];
    }

    function rowOf(id) {
        return rows().find((row) => row.dataset.playerId === String(id)) ?? null;
    }

    function field(row, name) {
        return row.querySelector(`[data-field="${name}"]`);
    }

    // 選んでいる人の数に合わせて、表示を変える。盤タップ入力にも知らせる
    function refresh(removed = null) {
        const list = rows();

        rowsEmpty.classList.toggle('hidden', list.length > 0);
        roundsAllBox.classList.toggle('hidden', list.length < 2);
        if (submitButton) submitButton.textContent = list.length >= 2 ? `${list.length}人分をまとめて記録する` : '記録する';

        // プレイ中の人のボタンは、選んでいる人を押された状態にする
        root.querySelectorAll('[data-player-id]').forEach((button) => {
            const on = rowOf(button.dataset.playerId) !== null;
            button.setAttribute('aria-pressed', String(on));
            button.querySelector('[data-check]')?.classList.toggle('hidden', !on);
        });

        form.dispatchEvent(
            new CustomEvent('score-players-change', {
                detail: {
                    removed,
                    players: list.map((row) => ({
                        id: row.dataset.playerId,
                        nickname: row.dataset.playerName,
                        rounds: field(row, 'rounds'),
                        remaining: field(row, 'remaining_points'),
                        row,
                    })),
                },
            }),
        );
    }

    // 1人分の行を足す。values は、入力エラーで戻ってきたときの数字
    function addRow(id, nickname, values = {}) {
        const fragment = rowTemplate.content.cloneNode(true);
        const row = fragment.querySelector('[data-row]');
        const index = nextIndex++;

        row.dataset.playerId = String(id);
        row.dataset.playerName = nickname;
        row.querySelector('[data-row-name]').textContent = nickname;

        for (const name of ['id', 'rounds', 'remaining_points']) {
            const input = field(row, name);
            input.name = `players[${index}][${name}]`;
            input.id = `players-${index}-${name}`;
            row.querySelector(`[data-label="${name}"]`)?.setAttribute('for', input.id);
        }
        field(row, 'id').value = id;
        field(row, 'rounds').value = values.rounds ?? (rows().length > 0 ? roundsAll.value : '');
        field(row, 'remaining_points').value = values.remaining_points ?? '';

        row.querySelector('[data-row-remove]').addEventListener('click', () => removeRow(row));

        rowsBox.append(fragment);
        return row;
    }

    function removeRow(row) {
        row.remove();
        if (rows().length < 2) roundsAll.value = '';
        refresh(row.dataset.playerId);
    }

    function select(id, nickname) {
        stopCamera();

        const existing = rowOf(id);
        if (existing) {
            setNote(`${nickname}様は、もう選んでいます。`);
            field(existing, 'rounds').focus();
            return;
        }
        if (rows().length >= MAX_PLAYERS) {
            setNote(`まとめて記録できるのは${MAX_PLAYERS}人までです。`, true);
            return;
        }

        setNote('');
        const row = addRow(id, nickname);
        refresh();
        // 1人目は、そのままラウンド数を入れられるようにする（2人目からは、続けて選びやすいようにフォーカスを動かさない）
        if (rows().length === 1) field(row, 'rounds').focus();
    }

    // QRの中身をサーバーに送って、だれの会員証かを調べる
    async function lookup(code) {
        if (busy) return;
        busy = true;

        try {
            const response = await fetch(root.dataset.lookupUrl, {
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

            // サーバーが用意した返事（200 と 422）以外は、中身をそのまま画面に出さない
            if (response.status !== 200 && response.status !== 422) {
                setNote('エラーが起きました。もう一度読み取ってください。', true);
                return;
            }

            const data = await response.json();

            if (response.ok && data.ok === true) {
                select(data.id, data.nickname);
            } else {
                setNote(data.message ?? '読み取れませんでした。', true);
                // 同じQRを連続で問い合わせないように、少し待つ
                await new Promise((resolve) => setTimeout(resolve, 2000));
            }
        } catch {
            setNote('通信エラーです。もう一度読み取ってください。', true);
        } finally {
            busy = false;
        }
    }

    // 1. プレイ中の人のボタン（選んでいる人をもう一度押すと外れる）
    root.querySelectorAll('[data-player-id]').forEach((button) => {
        button.addEventListener('click', () => {
            const existing = rowOf(button.dataset.playerId);
            if (existing) {
                removeRow(existing);
                setNote('');
            } else {
                select(button.dataset.playerId, button.dataset.playerName);
            }
        });
    });

    // 2. カメラ
    cameraButton.addEventListener('click', async () => {
        if (camera.active) {
            stopCamera();
            setNote('');
            return;
        }

        if (!camera.supported) {
            setNote('この環境ではカメラを使えません（HTTPSのページで開いてください）。', true);
            return;
        }

        try {
            await camera.start();
            showCameraState();
            setNote('会員証QRをカメラにかざしてください。');
        } catch {
            showCameraState();
            setNote('カメラを起動できませんでした。ブラウザでカメラを許可してください。', true);
        }
    });

    switchButton.addEventListener('click', async () => {
        try {
            await camera.switchFacing();
            showCameraState();
        } catch {
            showCameraState();
            setNote('カメラを起動できませんでした。ブラウザでカメラを許可してください。', true);
        }
    });

    // 全員のラウンド数：入れたら、全員の欄に同じ数字を入れる（あとから1人だけ直すこともできる）
    roundsAll.addEventListener('input', () => {
        for (const row of rows()) field(row, 'rounds').value = roundsAll.value;
    });

    // だれも選んでいないまま「記録する」を押せないようにする
    form.addEventListener('submit', (event) => {
        if (rows().length === 0) {
            event.preventDefault();
            setNote('プレイした人を選ぶか、会員証QRを読み取ってください。', true);
            root.scrollIntoView({ block: 'start', behavior: 'smooth' });
        }
    });

    // 入力エラーや確認で戻ってきたときは、選んでいた人と数字をそのまま出す
    let initial = [];
    try {
        initial = JSON.parse(root.dataset.initial || '[]');
    } catch {
        initial = [];
    }
    if (Array.isArray(initial)) {
        for (const p of initial.slice(0, MAX_PLAYERS)) {
            if (p && p.id != null && !rowOf(p.id)) addRow(p.id, String(p.nickname ?? ''), p);
        }
    }

    // 盤タップ入力の準備が終わってから、最初の一覧を知らせる（読み込み順に関係なく受け取れるように）
    queueMicrotask(() => refresh());
}
