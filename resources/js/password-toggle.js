// パスワード入力欄の「表示／非表示」ボタン。
//   <button data-password-toggle="入力欄のid" aria-pressed="false">
// 5.1 担当の app.js にあった画面演出だけを取り出したもの（ログイン判定などは含めない）。

document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = document.getElementById(button.dataset.passwordToggle);
    if (!input) return;

    button.addEventListener('click', () => {
        const visible = input.type === 'text';
        input.type = visible ? 'password' : 'text';
        button.setAttribute('aria-pressed', String(!visible));
        button.setAttribute('aria-label', visible ? 'パスワードを表示' : 'パスワードを隠す');
    });
});
