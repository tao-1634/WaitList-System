// ダーツ01（ゼロワン）の点数計算。画面の部品を持たない「計算だけ」の関数なので、node だけで確かめられる。
//
// 1投は { mult, num } で表す。
//   num  : 1〜20（数字）、25（外側のブル）、50（BULL）、0（ミス・枠の外）
//   mult : 1＝シングル、2＝ダブル、3＝トリプル（ブルとミスは常に 1）
//
// ルール（ダーツマシンの01と同じ）
//   - スタートの点数（301 / 501）から、当たった点数を引いていく。ちょうど0で上がり。
//   - 1ラウンドは3投。
//   - 0より下になったら「バースト」。そのラウンドの点数はなかったことになり、ラウンドの最初の残りに戻る。
//     そのラウンドの残りの投げは無し（次のラウンドへ）。投げた本数には、バーストまでに投げた本数を数える。
//   - 上がり方は「どこで0にしてもよい」（オープンアウト）。ダブルで上がる決まり（ダブルアウト）は使わない。

export const MISS = 0;
export const OUTER_BULL = 25;
export const BULL = 50;

/** 1投が正しい形かどうか（保存しておいたデータを読み直すときにも使う） */
export function isValidThrow(t) {
    if (t === null || typeof t !== 'object') return false;
    const { mult, num } = t;
    if (num === MISS || num === OUTER_BULL || num === BULL) return mult === 1;
    return Number.isInteger(num) && num >= 1 && num <= 20 && [1, 2, 3].includes(mult);
}

/** 1投の点数 */
export function points(t) {
    return t.num === MISS || t.num === OUTER_BULL || t.num === BULL ? t.num : t.mult * t.num;
}

/** 画面に出す1投の名前（例：T20、D16、5、BULL、25、MISS） */
export function label(t) {
    if (t.num === MISS) return 'MISS';
    if (t.num === BULL) return 'BULL';
    if (t.num === OUTER_BULL) return '25';
    return (['', '', 'D', 'T'][t.mult] ?? '') + t.num;
}

/**
 * これまでの投げから、残りの点数・投げた本数・ラウンドごとの内訳を計算する。
 *
 * @param {number} start スタートの点数（301 / 501）
 * @param {Array<{mult:number,num:number}>} throws 投げた順
 * @returns {{
 *   remaining: number, darts: number, finished: boolean,
 *   rounds: Array<{throws: Array<{mult:number,num:number}>, scored: number, bust: boolean, remainingAfter: number}>,
 *   used: number,
 * }}
 *   used は計算に使った投げの数（上がったあとの余分な投げは数えない）。
 */
export function compute(start, throws) {
    let remaining = start;
    let finished = false;
    const rounds = [];
    let round = null;
    let used = 0;

    for (const t of throws) {
        if (finished) break;

        if (round === null) {
            round = { throws: [], scored: 0, bust: false, remainingAfter: remaining, startRemaining: remaining };
            rounds.push(round);
        }

        round.throws.push(t);
        used++;

        const after = remaining - points(t);

        if (after < 0) {
            // バースト：このラウンドは0点。ラウンドの最初の残りに戻して、次のラウンドへ
            round.bust = true;
            remaining = round.startRemaining;
        } else {
            remaining = after;
            if (remaining === 0) finished = true;
        }

        round.scored = round.startRemaining - remaining;
        round.remainingAfter = remaining;

        if (round.bust || finished || round.throws.length === 3) round = null;
    }

    return {
        remaining,
        darts: used,
        finished,
        used,
        rounds: rounds.map(({ startRemaining, ...r }) => r),
    };
}
