// Formatage des montants (XOF, sans décimales), pourcentages et dates, à la française.

export function fmt(n) {
    if (n === null || n === undefined || n === '') return '—';
    const v = Math.round(Number(n));
    const s = String(Math.abs(v)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    return (v < 0 ? '−' : '') + s;
}

export const F = (n) => (n === null || n === undefined ? '—' : `${fmt(n)} F`);

export const signedF = (n) => (n === null || n === undefined ? '—' : `${n > 0 ? '+' : ''}${fmt(n)} F`);

export function pct(n, digits = 2) {
    if (n === null || n === undefined) return '—';
    return `${Number(n).toFixed(digits).replace('.', ',').replace('-', '−')} %`;
}

export function evolution(n, unit = 'pct') {
    if (n === null || n === undefined) return null;
    const arrow = n > 0 ? '▲ +' : n < 0 ? '▼ ' : '= ';
    if (unit === 'pts') return `${arrow}${Number(n).toFixed(2).replace('.', ',').replace('-', '−')} pts`;
    if (unit === 'amount') return `${arrow}${fmt(n)} F`;
    return `${arrow}${Number(n).toFixed(2).replace('.', ',').replace('-', '−')} %`;
}

export const parseAmount = (v) => {
    const n = parseInt(String(v ?? '').replace(/[^0-9]/g, ''), 10);
    return Number.isNaN(n) ? '' : n;
};

const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const DAYS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];

export function dateFr(iso, withDay = false) {
    if (!iso) return '—';
    const [y, m, d] = iso.slice(0, 10).split('-').map(Number);
    const date = new Date(Date.UTC(y, m - 1, d));
    const base = `${String(d).padStart(2, '0')}/${String(m).padStart(2, '0')}/${y}`;
    return withDay ? `${DAYS[date.getUTCDay()]} ${base}` : base;
}

export function periodLabel(period) {
    if (!period) return '—';
    const [y, m] = period.split('-').map(Number);
    return `${MONTHS[m - 1]} ${y}`;
}

export const toneOfRate = (rate) => (rate === null || rate === undefined ? 'gray' : rate >= 90 ? 'green' : rate >= 75 ? 'orange' : 'red');
