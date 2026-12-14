import { Link, router } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import { Button, Card, Empty, Icon, PageHeader, Pill, Progress, Section, Segmented, cx } from '@/Components/ui';
import { F, evolution, fmt, pct, toneOfRate } from '@/lib/format';

const DAY_STATUSES = [
    ['T', 'Journées travaillées', '#00539F'],
    ['D', 'Demi-journées', '#00A7DE'],
    ['P', 'Pannes', '#B91C1C'],
    ['A', 'Affectés à un client', '#FF6501'],
    ['F', 'Fériés', '#94A3B8'],
    ['unset', 'Sans statut', '#CBD5E1'],
];

const TONE = { red: 'bg-red-700', orange: 'bg-orange-600', blue: 'bg-navy' };

export default function Dashboard({ period, hasLastClosed, data, trend, alerts, actions }) {
    return (
        <AppLayout title="Tableau de bord">
            <PageHeader
                title="Tableau de bord"
                subtitle="Pilotage de la flotte et du budget hebdomadaire"
                actions={
                    <>
                        {hasLastClosed && (
                            <Segmented
                                label="Période affichée"
                                value={period}
                                onChange={(v) => router.get('/', { periode: v }, { preserveScroll: true })}
                                options={[
                                    { value: 'cur', label: 'Semaine en cours' },
                                    { value: 'last', label: 'Dernière clôturée' },
                                ]}
                            />
                        )}
                        <Button variant="secondary" onClick={() => window.print()}>
                            <Icon name="print" />
                            Imprimer / PDF
                        </Button>
                    </>
                }
            />

            <div className="grid gap-5" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(340px, 1fr))' }}>
                <Section title="Actions en attente" actions={<Pill tone={actions.length ? 'blue' : 'green'}>{actions.length}</Pill>} bodyClassName="flex flex-col gap-3 p-5">
                    {actions.length === 0 && <p className="text-sm text-slate-600">Rien n'attend votre décision.</p>}
                    {actions.map((a, i) => (
                        <div key={i} className="flex items-center gap-3.5 rounded-xl border border-slate-200 p-3">
                            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span className="text-sm font-bold">{a.title}</span>
                                <span className="text-[13px] text-slate-600">{a.detail}</span>
                            </div>
                            <Link href={a.href} className="flex min-h-10 flex-none items-center rounded-[10px] border border-navy px-3.5 text-[13px] font-bold text-navy">
                                {a.cta}
                            </Link>
                        </div>
                    ))}
                </Section>

                <Section title="Alertes" actions={<Pill tone={alerts.length ? 'red' : 'green'}>{alerts.length}</Pill>} bodyClassName="flex max-h-[420px] flex-col overflow-y-auto px-5 py-2">
                    {alerts.length === 0 && <p className="py-3 text-sm text-slate-600">Aucune alerte.</p>}
                    {alerts.map((a, i) => (
                        <Link key={i} href={a.href} className="flex items-start gap-3 border-b border-slate-100 py-2.5 last:border-0">
                            <span aria-hidden="true" className={cx('mt-1.5 size-2.5 flex-none rounded-full', TONE[a.tone])} />
                            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span className="text-sm font-semibold">{a.title}</span>
                                <span className="text-[13px] text-slate-600">{a.detail}</span>
                            </div>
                            <Pill tone={a.tone === 'blue' ? 'blue' : a.tone}>{a.tag}</Pill>
                        </Link>
                    ))}
                </Section>
            </div>

            {!data ? (
                <Empty title="Aucune semaine à afficher">Créez la première semaine depuis le budget prévisionnel.</Empty>
            ) : (
                <Indicators data={data} trend={trend} />
            )}
        </AppLayout>
    );
}

function Indicators({ data, trend }) {
    const maxTruck = Math.max(1, ...data.trucks.map((t) => Math.max(t.realized, t.adjusted)));
    const totalDays = DAY_STATUSES.reduce((a, [k]) => a + (data.days[k] || 0), 0);
    const budget = data.budget;

    return (
        <>
            <section className="flex flex-col gap-3" aria-labelledby="h-rec">
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="h-rec" className="text-lg font-bold">
                        Recettes des camions · {data.week.label}
                    </h2>
                    <span className="text-[13px] text-slate-600">{data.compare_label}</span>
                </div>
                <div className="grid gap-4" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(190px, 1fr))' }}>
                    {data.kpis.map((k) => {
                        const hl = k.key === 'rate';
                        const ev = evolution(k.evolution, k.unit);
                        const good = k.key === 'gap' ? k.evolution > 0 : k.evolution > 0;
                        return (
                            <div key={k.key} className={cx('flex flex-col gap-1.5 rounded-2xl border px-[18px] py-4', hl ? 'border-navy bg-navy text-white' : 'border-slate-200 bg-white')}>
                                <span className={cx('text-[13px] font-semibold', hl ? 'text-[#d6e6f7]' : 'text-slate-600')}>{k.label}</span>
                                <span className={cx('text-2xl font-extrabold', !hl && k.key === 'gap' && k.value < 0 && 'text-red-700')}>{k.unit === 'pts' ? pct(k.value) : F(k.value)}</span>
                                <span className={cx('text-xs font-bold', hl ? 'text-white' : ev === null ? 'text-slate-500' : good ? 'text-green-700' : 'text-red-700')}>{ev ? `${ev} vs sem. préc.` : '—'}</span>
                            </div>
                        );
                    })}
                </div>
            </section>

            <div className="grid gap-5" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(420px, 1fr))' }}>
                <Section
                    title="Réalisé vs objectif ajusté, par camion"
                    actions={
                        <div className="flex gap-3.5 text-xs text-slate-600">
                            <Legend color="#00539F">Réalisé</Legend>
                            <Legend color="#B9DDF3">Objectif ajusté</Legend>
                        </div>
                    }
                    bodyClassName="flex flex-col gap-3.5 p-5"
                >
                    {data.trucks.map((t) => (
                        <div key={t.plate} className="grid items-center gap-3" style={{ gridTemplateColumns: '150px 1fr 70px' }}>
                            <div className="flex flex-col">
                                <span className="text-[13px] font-bold">{t.plate}</span>
                                <span className="text-xs text-slate-600">{t.driver}</span>
                            </div>
                            <div className="relative h-[22px] rounded-md bg-slate-100">
                                <div className="absolute inset-y-0 left-0 rounded-md bg-sky-200" style={{ width: `${(t.adjusted / maxTruck) * 100}%` }} />
                                <div className="absolute inset-y-[5px] left-0 rounded bg-navy" style={{ width: `${(t.realized / maxTruck) * 100}%` }} />
                            </div>
                            <span className={cx('text-right text-[13px] font-bold', { green: 'text-green-700', orange: 'text-orange-700', red: 'text-red-700', gray: 'text-slate-500' }[toneOfRate(t.rate)])}>{pct(t.rate, 1)}</span>
                        </div>
                    ))}
                </Section>

                <Trend trend={trend} />
            </div>

            <div className="grid gap-5" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(420px, 1fr))' }}>
                <Section title={`Budget global · ${data.week.code}`} actions={<Link href="/budget" className="text-[13px] font-semibold text-navy">Ouvrir le budget</Link>} bodyClassName="flex flex-col gap-4 p-5">
                    <div className="grid grid-cols-3 gap-3">
                        <MiniTile label="Budget validé" value={F(budget.validated_total)} />
                        <MiniTile label="Consommé" value={F(budget.spent_total)} />
                        <MiniTile label={data.week.status === 'cloturee' ? 'Reliquat global' : 'Reste disponible'} value={F(data.week.status === 'cloturee' ? budget.global_reliquat : budget.remaining_funds)} tone={budget.remaining_funds < 0 ? 'text-red-700' : 'text-green-700'} />
                    </div>
                    {budget.lines.filter((l) => l.validated !== null).map((l) => {
                        const over = l.spent > l.validated;
                        return (
                            <div key={l.id} className="flex flex-col gap-1.5">
                                <div className="flex justify-between gap-2 text-[13px]">
                                    <span className="font-semibold">{l.label}</span>
                                    <span className="text-slate-600">
                                        <strong className={over ? 'text-red-700' : 'text-slate-900'}>{l.rate === null ? '—' : `${Math.round(l.rate)} %`}</strong> · {fmt(l.spent)} / {fmt(l.validated)}
                                    </span>
                                </div>
                                <Progress value={l.spent} max={l.validated || 1} tone={over ? 'red' : 'navy'} />
                            </div>
                        );
                    })}
                </Section>

                <Section title="Activité de la flotte · jours-camions" actions={<Link href="/recettes" className="text-[13px] font-semibold text-navy">Voir la grille</Link>} bodyClassName="flex flex-col gap-4 p-5">
                    <div role="img" aria-label={DAY_STATUSES.map(([k, l]) => `${data.days[k] || 0} ${l.toLowerCase()}`).join(', ')} className="flex h-7 gap-0.5 overflow-hidden rounded-lg">
                        {DAY_STATUSES.filter(([k]) => data.days[k]).map(([k, , color]) => (
                            <div key={k} style={{ flex: `${data.days[k]} 1 0`, background: color }} />
                        ))}
                        {totalDays === 0 && <div className="flex-1 bg-slate-100" />}
                    </div>
                    <div className="grid gap-2.5" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))' }}>
                        {DAY_STATUSES.map(([k, label, color]) => (
                            <div key={k} className="flex items-center gap-2.5 rounded-xl border border-slate-200 p-2.5">
                                <span aria-hidden="true" className="size-3 flex-none rounded" style={{ background: color }} />
                                <div className="flex flex-col">
                                    <span className="text-lg font-extrabold">{data.days[k] || 0}</span>
                                    <span className="text-xs text-slate-600">{label}</span>
                                </div>
                            </div>
                        ))}
                    </div>
                    <p className="text-[13px] leading-relaxed text-slate-600">Coefficients appliqués à l'objectif journalier : journée 1 · demi-journée 0,5 · panne 1 · affecté 0 · férié 0 (modifiables dans Paramètres).</p>
                </Section>
            </div>
        </>
    );
}

function Trend({ trend }) {
    if (!trend.length) {
        return (
            <Section title="Évolution sur 12 semaines">
                <p className="text-sm text-slate-600">Disponible après la première semaine clôturée.</p>
            </Section>
        );
    }
    const max = Math.max(...trend.map((w) => w.realized), 1) * 1.1;
    const rates = trend.map((w) => w.rate ?? 0);
    const lo = Math.max(0, Math.floor((Math.min(...rates) - 5) / 5) * 5);
    const hi = Math.min(150, Math.ceil((Math.max(...rates) + 5) / 5) * 5);
    const n = trend.length;
    const points = trend.map((w, i) => `${(i + 0.5) * (1200 / n)},${(((hi - (w.rate ?? lo)) / (hi - lo || 1)) * 200).toFixed(1)}`).join(' ');

    return (
        <Section
            title="Évolution sur 12 semaines"
            actions={
                <div className="flex gap-3.5 text-xs text-slate-600">
                    <Legend color="#00A7DE">Recettes</Legend>
                    <Legend color="#FF6501" line>
                        Taux de réalisation
                    </Legend>
                </div>
            }
            bodyClassName="flex flex-col gap-2 p-5"
        >
            <div className="flex gap-2">
                <div aria-hidden="true" className="flex h-[200px] w-11 flex-col justify-between text-right text-[11px] text-slate-500">
                    <span>{fmt(Math.round(max / 1e5) / 10)} M</span>
                    <span>0</span>
                </div>
                <div role="img" aria-label={`Recettes hebdomadaires de ${trend[0].code} à ${trend[n - 1].code}`} className="relative h-[200px] flex-1 border-b border-slate-300">
                    <div className="absolute inset-0 flex items-end">
                        {trend.map((w, i) => (
                            <div key={w.code} className="flex h-full flex-1 items-end justify-center" title={`${w.code} : ${F(w.realized)} · ${pct(w.rate)}`}>
                                <div className={cx('w-[56%] rounded-t-md', i === n - 1 ? 'bg-navy' : 'bg-sky')} style={{ height: `${(w.realized / max) * 100}%` }} />
                            </div>
                        ))}
                    </div>
                    <svg viewBox="0 0 1200 200" preserveAspectRatio="none" aria-hidden="true" className="absolute inset-0 size-full overflow-visible">
                        <polyline points={points} fill="none" stroke="#FF6501" strokeWidth="3" strokeLinejoin="round" vectorEffect="non-scaling-stroke" />
                    </svg>
                </div>
                <div aria-hidden="true" className="flex h-[200px] w-11 flex-col justify-between text-[11px] text-orange-700">
                    <span>{hi} %</span>
                    <span>{lo} %</span>
                </div>
            </div>
            <div aria-hidden="true" className="mx-[52px] flex text-[11px] text-slate-500">
                {trend.map((w) => (
                    <span key={w.code} className="flex-1 text-center">
                        {w.code}
                    </span>
                ))}
            </div>
        </Section>
    );
}

function Legend({ color, line, children }) {
    return (
        <span className="flex items-center gap-1.5">
            <span aria-hidden="true" className={line ? 'h-[3px] w-3.5 rounded' : 'size-2.5 rounded-[3px]'} style={{ background: color }} />
            {children}
        </span>
    );
}

function MiniTile({ label, value, tone = 'text-slate-900' }) {
    return (
        <Card className="flex flex-col gap-1 border-0 bg-slate-50 p-3">
            <span className="text-xs font-semibold text-slate-600">{label}</span>
            <span className={cx('text-lg font-extrabold', tone)}>{value}</span>
        </Card>
    );
}
