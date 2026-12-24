// Spin wheel "market stall" colours. Every part takes a fixed shade step of a primary palette (50-950), so a new main
// colour re-themes the whole stall. Same rules as SpinWheelService::stallColors() on the server (keep them in step).

export const NEUTRAL = { 50: '#ffffff', 100: '#f7f7f7', 200: '#ebebeb', 300: '#d7d7d7', 400: '#bbbbbb', 500: '#9e9e9e', 600: '#6f6f6f', 700: '#414141', 800: '#212121', 900: '#0d0d0d', 950: '#000000' };
const N = NEUTRAL;

export const RIM_STYLES = ['pegs', 'studs', 'gloss', 'metal', 'marquee', 'candy'];

function lum(hex) {
    const c = [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16) / 255).map(v => (v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4)));
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
}
export function contrast(a, b) { const x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); }
function onColor(bg) { return contrast(bg, N[50]) >= contrast(bg, N[900]) ? N[50] : N[900]; }

/** Port of ThemeService::generatePalette: seed at 500, the other stops at fixed HSL lightness. */
export function makePalette(seed) {
    const r = parseInt(seed.slice(1, 3), 16) / 255, g = parseInt(seed.slice(3, 5), 16) / 255, b = parseInt(seed.slice(5, 7), 16) / 255;
    const max = Math.max(r, g, b), min = Math.min(r, g, b), d = max - min, l = (max + min) / 2, den = 1 - Math.abs(2 * l - 1);
    let h = 0, s = 0;
    if (d !== 0 && den !== 0) { s = d / den; h = max === r ? (g - b) / d : max === g ? (b - r) / d + 2 : (r - g) / d + 4; h = (h < 0 ? h + 6 : h) * 60; }
    const STOPS = { 50: 0.95, 100: 0.9, 200: 0.8, 300: 0.7, 400: 0.6, 600: 0.4, 700: 0.3, 800: 0.2, 900: 0.1, 950: 0.05 };
    const out = { 500: seed.toLowerCase() };
    Object.keys(STOPS).forEach(k => {
        const L = STOPS[k], c = (1 - Math.abs(2 * L - 1)) * s, x = c * (1 - Math.abs(((h / 60) % 2) - 1)), m = L - c / 2;
        const [r1, g1, b1] = h < 60 ? [c, x, 0] : h < 120 ? [x, c, 0] : h < 180 ? [0, c, x] : h < 240 ? [0, x, c] : h < 300 ? [x, 0, c] : [c, 0, x];
        const ext = k === '50' || k === '950';
        const hx = v => Math.max(0, Math.min(255, ext ? Math.floor((v + m) * 255 + 0.49999) : Math.round((v + m) * 255))).toString(16).padStart(2, '0');
        out[k] = '#' + hx(r1) + hx(g1) + hx(b1);
    });
    return out;
}

/**
 * Stall colours for palette p. `count` segment colours; `dark` = the customer app's dark mode; `over` = admin overrides
 * per part (awning, tag, label, board, sign, frame, button, bulbs), each replacing its palette shade in light and dark.
 */
export function buildStall(p, rim, dark, count = 8, over = {}) {
    over = over || {};
    const steps = [500, 600, 700, 800, 900, 950];
    const strong = over.button || steps.map(k => p[k]).find(c => contrast(c, N[50]) >= 4.5) || p[950];
    const awning = over.awning || p[500], board = over.board || (dark ? p[950] : p[50]), sign = over.sign || p[800];
    const deep = [];
    steps.forEach(k => { const c = p[k]; if (contrast(c, N[50]) >= 3 && !deep.some(x => Math.abs(lum(x) - lum(c)) < 0.02)) deep.push(c); });
    if (!deep.length) deep.push(p[950]);
    const segs = Array.from({ length: count }, (_, i) => (i % 2 ? [N[800], N[700]][(i >> 1) % 2] : deep[(i >> 1) % deep.length]));
    return {
        segs,
        stripes: [awning, dark ? N[100] : N[50]], frame: over.frame || p[900], board, border: dark ? p[700] : p[800],
        sign, signText: onColor(sign), sub: onColor(board) === N[50] ? N[400] : N[700], tag: over.tag || awning, tagText: onColor(over.tag || awning), string: dark ? N[500] : N[600],
        strong, strongText: onColor(strong), ink: dark ? (over.button || p[400]) : strong, bulb: over.bulbs || p[200],
        rim: over.awning || (rim === 'marquee' ? p[800] : p[500]), rim2: N[50], lineColor: over.board || (dark ? p[900] : p[50]), hub: sign, hubIcon: onColor(sign), label: over.label || N[50],
        receipt: dark ? { bg: N[900], ink: N[50], muted: N[400], line: N[600] } : { bg: N[50], ink: N[800], muted: N[600], line: N[500] },
        screen: dark ? { bg: N[950], block: N[800], block2: N[700], bar: N[900] } : { bg: N[100], block: N[200], block2: N[300], bar: N[50] },
    };
}

/** Lighter / darker version of a colour (rim shading). */
export function shade(hex, amt) {
    const v = [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16));
    return '#' + v.map(x => Math.round(amt >= 0 ? x + (255 - x) * amt : x * (1 + amt)).toString(16).padStart(2, '0')).join('');
}
