import { useEffect } from 'react';
import { fmt, parseAmount } from '@/lib/format';

const cx = (...c) => c.filter(Boolean).join(' ');

const BUTTON = {
    primary: 'bg-navy text-white hover:bg-[#003b73] border border-navy',
    secondary: 'bg-white text-slate-900 border border-slate-300 hover:bg-slate-50',
    success: 'bg-green-700 text-white border border-green-700 hover:bg-green-800',
    danger: 'bg-red-700 text-white border border-red-700 hover:bg-red-800',
    'danger-outline': 'bg-white text-red-700 border border-red-300 hover:bg-red-50',
    soft: 'bg-navy-50 text-navy border border-transparent hover:bg-[#d6e6f7]',
    ghost: 'bg-transparent text-navy border border-transparent hover:underline',
};

export function Button({ variant = 'primary', size = 'md', className, type = 'button', ...props }) {
    return (
        <button
            type={type}
            className={cx(
                'inline-flex items-center justify-center gap-2 rounded-[10px] font-bold transition disabled:cursor-not-allowed disabled:opacity-50',
                size === 'sm' ? 'min-h-9 px-3 text-xs' : 'min-h-11 px-4 text-sm',
                BUTTON[variant],
                className,
            )}
            {...props}
        />
    );
}

const TONES = {
    blue: 'bg-navy-50 text-navy',
    green: 'bg-green-100 text-green-700',
    orange: 'bg-orange-100 text-orange-700',
    red: 'bg-red-100 text-red-700',
    gray: 'bg-slate-100 text-slate-600',
    purple: 'bg-violet-100 text-violet-700',
    dark: 'bg-slate-200 text-slate-900',
};

export function Pill({ tone = 'blue', className, children }) {
    return <span className={cx('inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-bold', TONES[tone], className)}>{children}</span>;
}

export function Card({ className, children, ...props }) {
    return (
        <section className={cx('rounded-2xl border border-slate-200 bg-white', className)} {...props}>
            {children}
        </section>
    );
}

export function Section({ title, subtitle, actions, children, className, bodyClassName = 'p-5' }) {
    return (
        <Card className={className}>
            {(title || actions) && (
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                    <div className="flex flex-col gap-0.5">
                        {title && <h2 className="text-base font-bold">{title}</h2>}
                        {subtitle && <p className="text-[13px] text-slate-600">{subtitle}</p>}
                    </div>
                    {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
                </div>
            )}
            <div className={bodyClassName}>{children}</div>
        </Card>
    );
}

export function Tile({ label, value, sub, highlight = false, valueClass }) {
    return (
        <div className={cx('flex flex-col gap-1.5 rounded-2xl border px-[18px] py-4', highlight ? 'border-navy bg-navy' : 'border-slate-200 bg-white')}>
            <span className={cx('text-[13px] font-semibold', highlight ? 'text-[#d6e6f7]' : 'text-slate-600')}>{label}</span>
            <span className={cx('text-[22px] font-extrabold tracking-tight', highlight ? 'text-white' : valueClass || 'text-slate-900')}>{value}</span>
            {sub && <span className={cx('text-xs', highlight ? 'text-[#d6e6f7]' : 'text-slate-600')}>{sub}</span>}
        </div>
    );
}

export function Tiles({ children, min = 180 }) {
    return (
        <div className="grid gap-4" style={{ gridTemplateColumns: `repeat(auto-fit, minmax(${min}px, 1fr))` }}>
            {children}
        </div>
    );
}

export function PageHeader({ title, subtitle, actions }) {
    return (
        <div className="flex flex-wrap items-end justify-between gap-4">
            <div className="flex flex-col gap-1.5">
                <h1 className="text-[28px] font-extrabold tracking-tight text-navy-dark">{title}</h1>
                {subtitle && <p className="text-sm text-slate-600">{subtitle}</p>}
            </div>
            {actions && <div className="no-print flex flex-wrap items-center gap-2.5">{actions}</div>}
        </div>
    );
}

export function Segmented({ options, value, onChange, label }) {
    return (
        <div role="tablist" aria-label={label} className="no-print flex flex-wrap gap-1 rounded-xl bg-slate-200 p-1">
            {options.map((o) => (
                <button
                    key={o.value}
                    type="button"
                    role="tab"
                    aria-selected={value === o.value}
                    onClick={() => onChange(o.value)}
                    className={cx('min-h-10 rounded-[9px] px-4 text-sm font-bold', value === o.value ? 'bg-white text-navy shadow-sm' : 'text-slate-700')}
                >
                    {o.label}
                </button>
            ))}
        </div>
    );
}

export function Field({ label, error, help, children, className, htmlFor }) {
    return (
        <div className={cx('flex flex-col gap-1.5', className)}>
            {label && (
                <label htmlFor={htmlFor} className="text-[13px] font-semibold text-slate-700">
                    {label}
                </label>
            )}
            {children}
            {help && !error && <span className="text-xs text-slate-600">{help}</span>}
            {error && (
                <span role="alert" className="text-xs font-semibold text-red-700">
                    {error}
                </span>
            )}
        </div>
    );
}

const INPUT = 'min-h-11 w-full rounded-[10px] border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-navy focus:outline-none focus:ring-2 focus:ring-navy/20';

export function Input({ className, ...props }) {
    return <input className={cx(INPUT, className)} {...props} />;
}

export function Select({ className, children, ...props }) {
    return (
        <select className={cx(INPUT, 'px-2.5', className)} {...props}>
            {children}
        </select>
    );
}

export function Textarea({ className, ...props }) {
    return <textarea className={cx(INPUT, 'py-2.5', className)} rows={3} {...props} />;
}

/** Saisie d'un montant en F CFA : chiffres seulement, affiché avec séparateur de milliers. */
export function MoneyInput({ value, onChange, className, ...props }) {
    return (
        <input
            inputMode="numeric"
            className={cx(INPUT, 'text-right tabular-nums', className)}
            value={value === '' || value === null || value === undefined ? '' : fmt(value)}
            onChange={(e) => onChange(parseAmount(e.target.value))}
            {...props}
        />
    );
}

export function Modal({ open, onClose, title, subtitle, children, footer, wide = false }) {
    useEscape(open, onClose);
    if (!open) return null;
    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-[#0a2e5c]/45 p-5" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
            <div role="dialog" aria-modal="true" aria-label={title} className={cx('flex max-h-[92vh] w-full flex-col gap-4 overflow-y-auto rounded-[18px] bg-white p-6 shadow-2xl', wide ? 'max-w-2xl' : 'max-w-lg')}>
                <DialogHead title={title} subtitle={subtitle} onClose={onClose} />
                {children}
                {footer && <div className="flex flex-wrap justify-end gap-2.5 pt-1">{footer}</div>}
            </div>
        </div>
    );
}

export function Drawer({ open, onClose, title, subtitle, children, footer }) {
    useEscape(open, onClose);
    if (!open) return null;
    return (
        <div className="fixed inset-0 z-50 flex justify-end bg-[#0a2e5c]/45" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
            <div role="dialog" aria-modal="true" aria-label={title} className="flex h-full w-full max-w-[540px] flex-col gap-4 overflow-y-auto bg-white p-6 shadow-2xl">
                <DialogHead title={title} subtitle={subtitle} onClose={onClose} />
                {children}
                {footer && <div className="mt-auto flex flex-wrap justify-between gap-2.5 pt-2">{footer}</div>}
            </div>
        </div>
    );
}

function DialogHead({ title, subtitle, onClose }) {
    return (
        <div className="flex items-start justify-between gap-2">
            <div className="flex flex-col gap-1">
                <h2 className="text-lg font-extrabold">{title}</h2>
                {subtitle && <span className="text-[13px] text-slate-600">{subtitle}</span>}
            </div>
            <button type="button" onClick={onClose} aria-label="Fermer" className="flex size-10 flex-none items-center justify-center rounded-[10px] bg-slate-100 text-slate-700">
                <Icon name="close" />
            </button>
        </div>
    );
}

function useEscape(open, onClose) {
    useEffect(() => {
        if (!open) return undefined;
        const h = (e) => e.key === 'Escape' && onClose();
        window.addEventListener('keydown', h);
        return () => window.removeEventListener('keydown', h);
    }, [open, onClose]);
}

export function Alert({ tone = 'red', title, children, action }) {
    const styles = {
        red: 'border-red-300 bg-red-50 text-red-900',
        orange: 'border-orange-300 bg-orange-50 text-orange-900',
        green: 'border-green-300 bg-green-50 text-green-900',
        blue: 'border-sky-200 bg-navy-50 text-navy-dark',
    };
    return (
        <div role={tone === 'red' ? 'alert' : 'status'} className={cx('flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3.5', styles[tone])}>
            <div className="flex flex-col gap-0.5">
                {title && <span className="text-sm font-bold">{title}</span>}
                {children && <span className="text-[13px]">{children}</span>}
            </div>
            {action}
        </div>
    );
}

export function Progress({ value, max, tone = 'navy', className = 'h-2' }) {
    const p = max > 0 ? Math.min(100, (value / max) * 100) : 0;
    const color = { navy: 'bg-navy', green: 'bg-green-700', red: 'bg-red-700', orange: 'bg-brand-orange', sky: 'bg-sky' }[tone];
    return (
        <div className={cx('overflow-hidden rounded bg-slate-100', className)}>
            <div className={cx('h-full rounded', color)} style={{ width: `${p}%` }} />
        </div>
    );
}

export function Empty({ title, children, action }) {
    return (
        <Card className="flex flex-col items-start gap-2 p-7">
            <h2 className="text-lg font-bold">{title}</h2>
            {children && <p className="text-sm text-slate-600">{children}</p>}
            {action}
        </Card>
    );
}

export const STATUS_TONES = {
    brouillon: 'gray',
    soumise: 'orange',
    rejetee: 'red',
    validee: 'green',
    decaissee: 'blue',
    en_cours: 'blue',
    en_cloture: 'orange',
    cloturee: 'green',
};

const ICONS = {
    dash: 'M3 3h7v9H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 16h7v5H3z',
    wallet: 'M3 7h15a3 3 0 0 1 3 3v7a3 3 0 0 1-3 3H3zM3 7V5a2 2 0 0 1 2-2h11M16 14h.01',
    clip: 'M9 3h6v3H9zM6 5h12v16H6zM9 11h6M9 15h6',
    check: 'M9 11l3 3 8-8M20 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11',
    day: 'M4 5h16v15H4zM4 10h16M8 3v4M16 3v4',
    coins: 'M12 3v18M17 7H9.5a3 3 0 0 0 0 6h5a3 3 0 0 1 0 6H6',
    wrench: 'M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z',
    users: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8',
    lock: 'M5 11h14v10H5zM8 11V7a4 4 0 0 1 8 0v4',
    chart: 'M14 3H6v18h12V7zM14 3v4h4M9 17v-3M12 17v-6M15 17v-2',
    db: 'M4 6c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3zM4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3',
    sliders: 'M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M14 4v4M8 10v4M16 16v4',
    list: 'M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01',
    bank: 'M3 21h18M4 18h16M6 18v-7M10 18v-7M14 18v-7M18 18v-7M3 9l9-5 9 5z',
    close: 'M18 6L6 18M6 6l12 12',
    print: 'M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z',
    download: 'M12 3v12M7 10l5 5 5-5M5 21h14',
    logout: 'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9',
    ok: 'M20 6L9 17l-5-5',
    menu: 'M4 6h16M4 12h16M4 18h16',
};

export function Icon({ name, size = 18, className }) {
    return (
        <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" className={className}>
            <path d={ICONS[name]} />
        </svg>
    );
}

export { cx };
