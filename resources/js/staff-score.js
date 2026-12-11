// スコア入力の画面の「プレイした人」。選び方は2つだけ（手で名前を打つことはできない）。
//   1. ダーツをプレイ中の人のボタンを押す
//   2. 会員証QRをカメラで読み取る
// 選んだ人のID（users.id）を、隠し項目 player_id に入れてフォームで送る。

import { createQrCamera, switchLabel } from './qr-camera';

const root = document.getElementById('score-player');

if (root) {
    const form = root.closest('form');
    const playerId = form.querySelector('input[name="player_id"]');
    const selected = document.getElementById('player-selected');
    const selectedName = document.getElementById('player-selected-name');
    const chooser = document.getElementById('player-chooser');
    const video = root.querySelector('video');
    const cameraButton = document.getElementById('player-camera');
    const switchButton = document.getElementById('player-camera-switch');
    const note = document.getElementById('player-note');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    let busy = false; // QRの問い合わせ中は、次の読み取りを受け付けない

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

    function select(id, nickname) {
        stopCamera();
        setNote('');
        playerId.value = id;
        selectedName.textContent = nickname;
        selected.classList.remove('hidden');
        chooser.classList.add('hidden');
        document.getElementById('darts_thrown').focus();
    }

    function clear() {
        playerId.value = '';
        selected.classList.add('hidden');
        chooser.classList.remove('hidden');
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

    // 1. プレイ中の人のボタン
    root.querySelectorAll('[data-player-id]').forEach((button) => {
        button.addEventListener('click', () => select(button.dataset.playerId, button.dataset.playerName));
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

    document.getElementById('player-clear').addEventListener('click', clear);

    // だれも選んでいないまま「記録する」を押せないようにする
    form.addEventListener('submit', (event) => {
        if (!playerId.value) {
            event.preventDefault();
            setNote('プレイした人を選ぶか、会員証QRを読み取ってください。', true);
            root.scrollIntoView({ block: 'start', behavior: 'smooth' });
        }
    });
}
