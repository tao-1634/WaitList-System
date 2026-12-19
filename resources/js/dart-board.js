// 画面に出すダーツ盤の形と、「どこをタップしたら何点か」の判定。
//
// 本物の盤（半径170mm）は、ダブル・トリプルの輪が8mmしかなく、スマホでは指で押し分けられない。
// そこで、見た目の比率を変えて輪を太くしている（数字の並びと、輪の順番は本物と同じ）。
// 座標は盤の中心が (0, 0)、上が −y。単位は viewBox（-200〜200）のまま。

import { BULL, OUTER_BULL } from './dart-count.js';

/** 盤の数字の並び（真上の20から時計回り） */
export const ORDER = [20, 1, 18, 4, 13, 6, 10, 15, 2, 17, 3, 19, 7, 16, 8, 11, 14, 9, 12, 5];

/** 各部分の半径（中心から外へ） */
export const RADIUS = {
    bull: 22, // BULL（内側のブル）
    outerBull: 40, // 外側のブル
    tripleIn: 95,
    tripleOut: 125,
    doubleIn: 150,
    doubleOut: 180, // ここまでが点数の入るところ
    rim: 200, // 数字を書く外枠（押しても何も入らない）
};

/**
 * 盤の上の位置 (x, y) が、何の1投になるか。点数の入らない外枠なら null。
 *
 * @param {number} x
 * @param {number} y
 * @param {{fatBull?: boolean}} options fatBull … 外側のブルも50点にする（ファットブル）
 * @returns {{mult:number,num:number}|null}
 */
export function hitAt(x, y, { fatBull = false } = {}) {
    const r = Math.hypot(x, y);

    if (r <= RADIUS.bull) return { mult: 1, num: BULL };
    if (r <= RADIUS.outerBull) return { mult: 1, num: fatBull ? BULL : OUTER_BULL };
    if (r > RADIUS.doubleOut) return null;

    // 真上を0度として、時計回りの角度。20の扇形は −9度〜+9度
    const deg = (Math.atan2(x, -y) * 180) / Math.PI;
    const index = Math.floor((((deg + 9) % 360) + 360) % 360 / 18);
    const num = ORDER[index];

    let mult = 1;
    if (r >= RADIUS.tripleIn && r < RADIUS.tripleOut) mult = 3;
    else if (r >= RADIUS.doubleIn) mult = 2;

    return { mult, num };
}

/** 中心からの角度 deg（真上0度・時計回り）、半径 r の点 */
function point(r, deg) {
    const rad = (deg * Math.PI) / 180;
    return [+(r * Math.sin(rad)).toFixed(2), +(-r * Math.cos(rad)).toFixed(2)];
}

/** 扇形の輪（半径 r1〜r2、角度 a1〜a2）の SVG パス */
function sector(r1, r2, a1, a2) {
    const [x1, y1] = point(r2, a1);
    const [x2, y2] = point(r2, a2);
    const [x3, y3] = point(r1, a2);
    const [x4, y4] = point(r1, a1);
    return `M${x1} ${y1}A${r2} ${r2} 0 0 1 ${x2} ${y2}L${x3} ${y3}A${r1} ${r1} 0 0 0 ${x4} ${y4}Z`;
}

const SVG_NS = 'http://www.w3.org/2000/svg';

function el(name, attrs) {
    const node = document.createElementNS(SVG_NS, name);
    for (const [k, v] of Object.entries(attrs)) node.setAttribute(k, v);
    return node;
}

/**
 * <svg> の中に盤を描く。各部分には data-hit="倍率-数字"（例：3-20、1-50）をつけるので、
 * 押したところを光らせるのに使える。
 */
export function drawBoard(svg, { colors }) {
    svg.replaceChildren();
    svg.setAttribute('viewBox', '-200 -200 400 400');

    svg.append(el('circle', { cx: 0, cy: 0, r: RADIUS.rim, fill: colors.rim }));

    ORDER.forEach((num, i) => {
        const a1 = i * 18 - 9;
        const a2 = a1 + 18;
        // シングルの地は、交互に暗い色と明るい色。輪は、交互に2色
        const single = i % 2 === 0 ? colors.dark : colors.light;
        const ring = i % 2 === 0 ? colors.ringA : colors.ringB;

        const parts = [
            [RADIUS.outerBull, RADIUS.tripleIn, single, 1],
            [RADIUS.tripleIn, RADIUS.tripleOut, ring, 3],
            [RADIUS.tripleOut, RADIUS.doubleIn, single, 1],
            [RADIUS.doubleIn, RADIUS.doubleOut, ring, 2],
        ];
        for (const [r1, r2, fill, mult] of parts) {
            svg.append(el('path', { d: sector(r1, r2, a1, a2), fill, stroke: colors.wire, 'stroke-width': 1, 'data-hit': `${mult}-${num}` }));
        }

        // ダブル・トリプルの輪の中に「D20」「T20」と書く（どこが2倍・3倍か、入力するスタッフがひと目で分かるように）。
        // 文字は押しても反応しない（pointer-events: none）ので、下の輪をタップしたことになる
        for (const [r, prefix] of [
            [(RADIUS.tripleIn + RADIUS.tripleOut) / 2, 'T'],
            [(RADIUS.doubleIn + RADIUS.doubleOut) / 2, 'D'],
        ]) {
            svg.append(ringLabel(point(r, i * 18), `${prefix}${num}`, colors));
        }

        const [tx, ty] = point((RADIUS.doubleOut + RADIUS.rim) / 2, i * 18);
        const text = el('text', {
            x: tx,
            y: ty,
            fill: colors.number,
            'font-size': 17,
            'font-weight': 900,
            'text-anchor': 'middle',
            'dominant-baseline': 'central',
            'pointer-events': 'none',
        });
        text.textContent = num;
        svg.append(text);
    });

    svg.append(el('circle', { cx: 0, cy: 0, r: RADIUS.outerBull, fill: colors.ringB, stroke: colors.wire, 'stroke-width': 1, 'data-hit': '1-25' }));
    svg.append(el('circle', { cx: 0, cy: 0, r: RADIUS.bull, fill: colors.ringA, stroke: colors.wire, 'stroke-width': 1, 'data-hit': '1-50' }));
    svg.append(ringLabel([0, -(RADIUS.bull + RADIUS.outerBull) / 2], '25', colors, 9));
    svg.append(ringLabel([0, 0], 'BULL', colors, 9));
}

/** 輪の中に書く小さな文字（白い字に黒いふち。赤・青どちらの輪の上でも読めるように） */
function ringLabel([x, y], textContent, colors, size = 11) {
    const text = el('text', {
        x,
        y,
        fill: colors.ringLabel ?? '#ffffff',
        stroke: colors.ringLabelStroke ?? '#11151f',
        'stroke-width': 2.4,
        'paint-order': 'stroke',
        'stroke-linejoin': 'round',
        'font-size': size,
        'font-weight': 900,
        'text-anchor': 'middle',
        'dominant-baseline': 'central',
        'pointer-events': 'none',
    });
    text.textContent = textContent;
    return text;
}
