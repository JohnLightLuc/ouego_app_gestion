import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Icon, Pill, STATUS_TONES, cx } from '@/Components/ui';

const NAV = [
    { label: 'Pilotage', items: [{ href: '/', label: 'Tableau de bord', icon: 'dash', module: 'kpi' }] },
    {
        label: 'Budget de la semaine',
        items: [
            { href: '/budget', label: 'Budget prévisionnel', icon: 'wallet', module: 'budget' },
            { href: '/annexe-approvisionnement', label: 'Annexe approvisionnement', icon: 'clip', module: 'annexes' },
            { href: '/annexe-bureau', label: 'Annexe bureau', icon: 'clip', module: 'annexes' },
            { href: '/validation', label: 'Validation & décaissement', icon: 'check', role: 'dg' },
        ],
    },
    {
        label: 'Saisie quotidienne',
        items: [
            { href: '/journee', label: 'Journée · courses', icon: 'day', module: 'saisie' },
            { href: '/recettes', label: 'Recettes des camions', icon: 'coins', module: 'saisie' },
            { href: '/maintenance', label: 'Pannes & maintenance', icon: 'wrench', module: 'flotte' },
            { href: '/chauffeurs', label: 'Chauffeurs', icon: 'users', module: 'saisie' },
        ],
    },
    { label: 'Flotte', items: [{ href: '/financement', label: 'Financement bancaire', icon: 'bank', module: 'flotte', role: 'dg' }] },
    {
        label: 'Clôture & bilans',
        items: [
            { href: '/cloture', label: 'Clôture de la semaine', icon: 'lock', module: 'cloture' },
            { href: '/bilans', label: 'Bilans', icon: 'chart', module: 'bilans' },
        ],
    },
    {
        label: 'Administration',
        items: [
            { href: '/referentiels', label: 'Référentiels', icon: 'db', module: 'referentiels' },
            { href: '/parametres', label: 'Paramètres', icon: 'sliders', role: 'dg' },
            { href: '/audit', label: "Journal d'audit", icon: 'list', role: 'dg' },
        ],
    },
];

const allowed = (user, item) => (!item.role || user.role === item.role) && (!item.module || user.modules === null || user.modules.includes(item.module));

export default function AppLayout({ title, children, weekSelector = true }) {
    const { auth, flash, errors, weeks, currentWeek, url } = { ...usePage().props, url: usePage().url };
    const user = auth.user;
    const path = url.split('?')[0];
    const [toast, setToast] = useState(flash.success);
    const [menuOpen, setMenuOpen] = useState(false);

    useEffect(() => {
        setToast(flash.success);
        if (!flash.success) return undefined;
        const t = setTimeout(() => setToast(null), 4500);
        return () => clearTimeout(t);
    }, [flash.success]);

    const changeWeek = (id) => router.get(path, { week: id }, { preserveScroll: true });
    const initials = user.name.split(' ').map((w) => w[0]).join('').slice(0, 2).toUpperCase();

    return (
        <div className="flex min-h-screen flex-wrap items-stretch bg-ground font-sans text-slate-900">
            <Head title={title} />
            <nav aria-label="Navigation principale" className={cx('box-border flex-[1_1_248px] flex-col gap-5 border-r border-slate-200 bg-white px-4 py-6 lg:flex lg:max-w-[260px]', menuOpen ? 'flex' : 'hidden')}>
                <div className="flex flex-col gap-1.5 px-2">
                    <img src="/images/logo-ouego.png" alt="OUEGO" className="block h-auto w-32" />
                    <span className="text-xs font-semibold tracking-wider text-slate-600 uppercase">Gestion interne</span>
                </div>
                {NAV.map((group) => {
                    const items = group.items.filter((i) => allowed(user, i));
                    if (!items.length) return null;
                    return (
                        <div key={group.label} className="flex flex-col gap-0.5">
                            <span className="px-2.5 pb-1.5 text-[11px] font-bold tracking-wider text-slate-500 uppercase">{group.label}</span>
                            {items.map((item) => {
                                const active = item.href === '/' ? path === '/' : path.startsWith(item.href);
                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        className={cx('flex min-h-10 items-center gap-2.5 rounded-[10px] px-2.5 text-sm', active ? 'bg-navy-50 font-bold text-navy' : 'font-medium text-slate-700 hover:bg-slate-50')}
                                    >
                                        <Icon name={item.icon} />
                                        <span>{item.label}</span>
                                    </Link>
                                );
                            })}
                        </div>
                    );
                })}
            </nav>

            <main className="flex min-w-0 flex-[999_1_560px] flex-col">
                <header data-app-header className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 bg-white px-8 py-3.5">
                    <div className="flex flex-wrap items-center gap-3">
                        <button type="button" className="flex size-11 items-center justify-center rounded-[10px] border border-slate-200 lg:hidden" onClick={() => setMenuOpen(!menuOpen)} aria-label="Menu" aria-expanded={menuOpen}>
                            <Icon name="menu" />
                        </button>
                        {weekSelector && weeks.length > 0 && (
                            <>
                                <label htmlFor="week-select" className="text-[13px] font-semibold text-slate-600">
                                    Semaine
                                </label>
                                <select
                                    id="week-select"
                                    value={currentWeek?.id ?? ''}
                                    onChange={(e) => changeWeek(e.target.value)}
                                    className="min-h-11 rounded-[10px] border border-slate-300 bg-white px-3 text-sm font-semibold"
                                >
                                    {weeks.map((w) => (
                                        <option key={w.id} value={w.id}>
                                            {w.label}
                                        </option>
                                    ))}
                                </select>
                                {currentWeek && <Pill tone={STATUS_TONES[currentWeek.status]}>{currentWeek.status_label}</Pill>}
                            </>
                        )}
                    </div>
                    <div className="flex items-center gap-2.5">
                        <div aria-hidden="true" className={cx('flex size-10 items-center justify-center rounded-full text-sm font-bold text-white', user.role === 'dg' ? 'bg-navy' : 'bg-brand-orange')}>
                            {initials}
                        </div>
                        <div className="flex flex-col">
                            <span className="text-sm font-bold">{user.name}</span>
                            <span className="text-xs text-slate-600">{user.modules ? 'Utilisateur autorisé' : user.role_label}</span>
                        </div>
                        <Link href="/deconnexion" method="post" as="button" className="ml-2 flex size-10 items-center justify-center rounded-[10px] border border-slate-200 text-slate-600 hover:bg-slate-50" aria-label="Se déconnecter">
                            <Icon name="logout" />
                        </Link>
                    </div>
                </header>

                <div className="mx-auto box-border flex w-full max-w-[1240px] flex-col gap-5 px-8 pt-7 pb-12">
                    {toast && (
                        <div role="status" className="flex items-center gap-2.5 rounded-xl border border-green-300 bg-green-100 px-4 py-3 text-sm font-semibold text-green-900">
                            <Icon name="ok" />
                            {toast}
                        </div>
                    )}
                    {flash.error && (
                        <div role="alert" className="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-900">
                            {flash.error}
                        </div>
                    )}
                    {errors.action && (
                        <div role="alert" className="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-900">
                            {errors.action}
                        </div>
                    )}
                    {children}
                </div>
            </main>
        </div>
    );
}
