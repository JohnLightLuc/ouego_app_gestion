import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { Button, Empty, Icon, PageHeader, Pill, Section, Segmented, Tile, Tiles, STATUS_TONES, cx } from '@/Components/ui';
import { F, fmt, pct, signedF, toneOfRate } from '@/lib/format';

const TABS = [
    { value: 'budget', label: 'Budget', export: 'budget' },
    { value: 'supply', label: 'Approvisionnements', export: 'approvisionnements' },
    { value: 'maintenance', label: 'Maintenance', export: 'maintenance' },
    { value: 'office', label: 'Bureau', export: 'bureau' },
    { value: 'revenue', label: 'Recettes', export: 'recettes' },
];
const RATE_CLASS = { green: 'text-green-700', orange: 'text-orange-700', red: 'text-red-700', gray: 'text-slate-500' };
const gapClass = (n) => (n > 0 ? 'text-red-700' : n < 0 ? 'text-green-700' : 'text-slate-600');

export default function Reports({ week, tab: initialTab, budget, supply, maintenance, office, revenue }) {
    const [tab, setTab] = useState(TABS.some((t) => t.value === initialTab) ? initialTab : 'budget');
    if (!week) {
        return (
            <AppLayout title="Bilans hebdomadaires">
                <Empty title="Aucune semaine" />
            </AppLayout>
        );
    }
    const current = TABS.find((t) => t.value === tab);
    const change = (v) => {
        setTab(v);
        window.history.replaceState(window.history.state, '', `/bilans?tab=${v}`);
    };

    return (
        <AppLayout title="Bilans hebdomadaires">
            <PageHeader
                title={`Bilans · ${week.label}`}
                subtitle={week.closed_at ? `Clôturée le ${week.closed_at}${week.closer ? ` par ${week.closer}` : ''}` : 'Bilan provisoire · la semaine n’est pas clôturée'}
                actions={
                    <>
                        <Pill tone={STATUS_TONES[week.status] ?? 'gray'}>{week.status_label}</Pill>
                        <a href={`/bilans/${week.id}/export/${current.export}`} className="inline-flex min-h-11 items-center gap-2 rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-bold text-slate-900 hover:bg-slate-50">
                            <Icon name="download" /> Exporter (Excel)
                        </a>
                        <Button variant="secondary" onClick={() => window.print()} className="gap-2">
                            <Icon name="print" /> Imprimer
                        </Button>
                    </>
                }
            />
            <div className="print:hidden">
                <Segmented label="Bilan" value={tab} onChange={change} options={TABS} />
            </div>
            {week.comment && <p className="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm">Commentaire de clôture : {week.comment}</p>}

            {tab === 'budget' && <BudgetReport data={budget} />}
            {tab === 'supply' && <SupplyReport data={supply} />}
            {tab === 'maintenance' && <MaintenanceReport data={maintenance} />}
            {tab === 'office' && <OfficeReport data={office} />}
            {tab === 'revenue' && <RevenueReport data={revenue} />}
        </AppLayout>
    );
}

function BudgetReport({ data }) {
    const { rows, totals } = data;
    return (
        <>
            <Tiles>
                <Tile label="Reliquat entrant" value={signedF(totals.carryover)} />
                <Tile label="Budget validé" value={F(totals.validated)} />
                <Tile label="Réalisé" value={F(totals.spent)} sub={totals.validated ? `${Math.round((totals.spent / totals.validated) * 100)} % du validé` : ''} />
                <Tile label="Reliquat sortant" value={signedF(totals.reliquat)} valueClass={totals.reliquat < 0 ? 'text-red-700' : 'text-green-700'} sub={`Fonds ${F(totals.funds)}`} highlight />
            </Tiles>
            <Section title="Prévu vs réalisé par rubrique" bodyClassName="overflow-x-auto">
                <table className="t min-w-[860px]">
                    <thead>
                        <tr>
                            <th scope="col" style={{ width: '26%' }}>Rubrique</th>
                            <th scope="col" className="num">Reliquat entrant</th>
                            <th scope="col" className="num">Prévu validé</th>
                            <th scope="col" className="num">Réalisé</th>
                            <th scope="col" className="num">Écart</th>
                            <th scope="col" className="num">Reliquat sortant</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((r) => (
                            <tr key={r.label}>
                                <th scope="row">{r.label}</th>
                                <td className="num">{signedF(r.carryover)}</td>
                                <td className="num">{F(r.validated)}</td>
                                <td className="num font-bold">{F(r.spent)}</td>
                                <td className={cx('num font-semibold', gapClass(r.gap))}>
                                    {signedF(r.gap)}
                                    {r.gap_pct !== null && <span className="block text-[11px]">{r.gap_pct > 0 ? '+' : ''}{fmt(r.gap_pct)} %</span>}
                                </td>
                                <td className={cx('num font-extrabold', r.reliquat < 0 ? 'text-red-700' : 'text-green-700')}>{signedF(r.reliquat)}</td>
                            </tr>
                        ))}
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row">Total</th>
                            <td className="num">{signedF(totals.carryover)}</td>
                            <td className="num">{F(totals.validated)}</td>
                            <td className="num">{F(totals.spent)}</td>
                            <td className={cx('num', gapClass(totals.spent - totals.validated))}>{signedF(totals.spent - totals.validated)}</td>
                            <td className="num">{signedF(totals.reliquat)}</td>
                        </tr>
                    </tfoot>
                </table>
            </Section>
        </>
    );
}

function SupplyReport({ data }) {
    const { rows, totals } = data;
    return (
        <>
            <Tiles>
                <Tile label="Courses réalisées" value={`${totals.done} / ${totals.planned}`} sub="Réalisées / prévues" />
                <Tile label="Coût réel" value={F(totals.real)} sub={`Prévu ${F(totals.estimated)}`} />
                <Tile label="Écart" value={signedF(totals.gap)} valueClass={gapClass(totals.gap)} sub={`Écart carburant ${signedF(totals.fuel_gap)}`} />
                <Tile label="Coût moyen par course" value={F(totals.avg)} sub={`Forfaits ${F(totals.allowances)}`} highlight />
            </Tiles>
            <Section title="Bilan par véhicule" bodyClassName="overflow-x-auto">
                {rows.length === 0 ? (
                    <p className="p-5 text-sm text-slate-600">Aucune course cette semaine.</p>
                ) : (
                    <table className="t min-w-[1100px]">
                        <thead>
                            <tr>
                                <th scope="col" style={{ width: '15%' }}>Véhicule</th>
                                <th scope="col" className="num">Courses</th>
                                <th scope="col">Quantités livrées</th>
                                <th scope="col" className="num">Frais de route</th>
                                <th scope="col" className="num">Carburant</th>
                                <th scope="col" className="num">Forfaits</th>
                                <th scope="col" className="num">Coût réel</th>
                                <th scope="col" className="num">Écart / prévu</th>
                                <th scope="col" className="num">Coût moyen</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={r.vehicle}>
                                    <th scope="row" className="font-normal">
                                        <div className="flex flex-col">
                                            <span className="font-bold">{r.vehicle}</span>
                                            <span className="text-xs text-slate-600">{r.driver ?? '—'}</span>
                                        </div>
                                    </th>
                                    <td className="num">
                                        {r.done} / {r.planned}
                                        {r.off_plan > 0 && <span className="block text-[11px] text-orange-700">+{r.off_plan} hors planning</span>}
                                    </td>
                                    <td className="text-[13px]">
                                        {Object.entries(r.quantities)
                                            .map(([u, q]) => `${fmt(q)} ${u}`)
                                            .join(' · ') || '—'}
                                    </td>
                                    <td className="num">{F(r.fees)}</td>
                                    <td className="num">
                                        {F(r.fuel)}
                                        {r.fuel_gap !== 0 && <span className={cx('block text-[11px]', gapClass(r.fuel_gap))}>{signedF(r.fuel_gap)}</span>}
                                    </td>
                                    <td className="num">{r.allowances ? F(r.allowances) : '—'}</td>
                                    <td className="num font-bold">{F(r.real)}</td>
                                    <td className={cx('num font-semibold', gapClass(r.gap))}>{signedF(r.gap)}</td>
                                    <td className="num">{F(r.avg)}</td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr>
                                <th scope="row">Total</th>
                                <td className="num">
                                    {totals.done} / {totals.planned}
                                </td>
                                <td>
                                    <br />
                                </td>
                                <td className="num">{F(totals.fees)}</td>
                                <td className="num">{F(totals.fuel)}</td>
                                <td className="num">{F(totals.allowances)}</td>
                                <td className="num">{F(totals.real)}</td>
                                <td className={cx('num', gapClass(totals.gap))}>{signedF(totals.gap)}</td>
                                <td className="num">{F(totals.avg)}</td>
                            </tr>
                        </tfoot>
                    </table>
                )}
            </Section>
        </>
    );
}

function MaintenanceReport({ data }) {
    return (
        <>
            <Tiles>
                <Tile label="Enveloppe validée" value={F(data.envelope)} />
                <Tile label="Dépensé" value={F(data.spent)} sub={`${data.interventions.length} intervention(s)`} />
                <Tile label="Reliquat" value={signedF(data.reliquat)} valueClass={data.reliquat < 0 ? 'text-red-700' : 'text-green-700'} highlight />
                <Tile label="Pannes sur la semaine" value={data.breakdowns} sub={`${data.days_down} jour(s) d'immobilisation`} />
            </Tiles>
            <div className="flex flex-wrap items-start gap-5">
                <Section title="Interventions" className="min-w-0 flex-[999_1_560px]" bodyClassName="overflow-x-auto">
                    {data.interventions.length === 0 ? (
                        <p className="p-5 text-sm text-slate-600">Aucune intervention.</p>
                    ) : (
                        <table className="t min-w-[760px]">
                            <thead>
                                <tr>
                                    <th scope="col">Date</th>
                                    <th scope="col">Camion</th>
                                    <th scope="col">Type</th>
                                    <th scope="col">Pièces / travaux</th>
                                    <th scope="col" className="num">Pièces</th>
                                    <th scope="col" className="num">Main-d'œuvre</th>
                                    <th scope="col" className="num">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                {data.interventions.map((i, k) => (
                                    <tr key={k}>
                                        <td>{i.date}</td>
                                        <th scope="row">{i.vehicle}</th>
                                        <td>{i.type}</td>
                                        <td>
                                            {i.parts}
                                            {i.provider && <span className="block text-xs text-slate-600">{i.provider}</span>}
                                        </td>
                                        <td className="num">{F(i.parts_amount)}</td>
                                        <td className="num">{F(i.labor)}</td>
                                        <td className="num font-bold">{F(i.total)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </Section>
                <Section title="Coût par camion" className="min-w-0 flex-[1_1_280px]" bodyClassName="px-5 py-1">
                    {data.by_vehicle.length === 0 && <p className="py-4 text-sm text-slate-600">—</p>}
                    {data.by_vehicle.map((v) => (
                        <div key={v.vehicle} className="flex justify-between border-b border-slate-100 py-2.5 text-sm last:border-0">
                            <strong>{v.vehicle}</strong>
                            <span>{F(v.total)}</span>
                        </div>
                    ))}
                </Section>
            </div>
        </>
    );
}

function OfficeReport({ data }) {
    return (
        <>
            <Tiles>
                <Tile label="Demandé" value={F(data.planned)} />
                <Tile label="Validé" value={F(data.validated)} />
                <Tile label="Dépensé" value={F(data.spent)} sub={`${data.unplanned.length} dépense(s) non prévue(s)`} />
                <Tile label="Reliquat" value={signedF(data.reliquat)} valueClass={data.reliquat < 0 ? 'text-red-700' : 'text-green-700'} highlight />
            </Tiles>
            <Section title="Prévu vs réalisé par besoin" bodyClassName="overflow-x-auto">
                <table className="t min-w-[640px]">
                    <thead>
                        <tr>
                            <th scope="col" style={{ width: '40%' }}>Besoin</th>
                            <th scope="col" className="num">Prévu</th>
                            <th scope="col" className="num">Réalisé</th>
                            <th scope="col" className="num">Écart</th>
                        </tr>
                    </thead>
                    <tbody>
                        {data.rows.map((r, i) => (
                            <tr key={i} className={r.status === 'deferred' ? 'opacity-60' : undefined}>
                                <th scope="row">
                                    {r.label}
                                    {r.status === 'deferred' && <span className="font-normal text-slate-500"> · reporté</span>}
                                </th>
                                <td className="num">{F(r.planned)}</td>
                                <td className="num font-bold">{F(r.spent)}</td>
                                <td className={cx('num', gapClass(r.gap))}>{signedF(r.gap)}</td>
                            </tr>
                        ))}
                        {data.unplanned.map((e, i) => (
                            <tr key={`u${i}`} className="bg-orange-50/50">
                                <th scope="row" className="font-normal">
                                    {e.label} <span className="text-xs text-orange-700">· non prévue, {e.date}</span>
                                </th>
                                <td className="num">—</td>
                                <td className="num font-bold">{F(e.amount)}</td>
                                <td className="num text-red-700">{signedF(e.amount)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Section>
        </>
    );
}

function RevenueReport({ data }) {
    const { rows, fleet, evolution } = data;
    return (
        <>
            <Tiles>
                <Tile label="Objectif ajusté" value={F(fleet.adjusted)} sub={`Attendu ${F(fleet.expected)}`} />
                <Tile label="Recettes" value={F(fleet.realized)} sub={evolution.realized !== null ? `${evolution.realized > 0 ? '+' : ''}${fmt(evolution.realized)} % vs ${evolution.previous}` : 'Pas de semaine précédente'} />
                <Tile label="Écart" value={signedF(fleet.gap)} valueClass={fleet.gap < 0 ? 'text-red-700' : 'text-green-700'} />
                <Tile label="Taux de réalisation" value={pct(fleet.rate)} valueClass={RATE_CLASS[toneOfRate(fleet.rate)]} sub={evolution.rate !== null ? `${evolution.rate > 0 ? '+' : ''}${fmt(evolution.rate)} pt vs ${evolution.previous}` : ''} highlight />
            </Tiles>
            <Section title="Bilan par camion" bodyClassName="overflow-x-auto">
                <table className="t min-w-[1000px]">
                    <thead>
                        <tr>
                            <th scope="col" style={{ width: '16%' }}>Camion</th>
                            <th scope="col" className="num">Attendu</th>
                            <th scope="col" className="num">Ajusté</th>
                            <th scope="col" className="num">Recettes</th>
                            <th scope="col" className="num">Écart</th>
                            <th scope="col" className="num">Taux</th>
                            <th scope="col" className="text-center">T · D · P · A · F</th>
                            <th scope="col" className="num">Solde chauffeur</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((r) => (
                            <tr key={r.plate}>
                                <th scope="row" className="font-normal">
                                    <div className="flex flex-col">
                                        <span className="font-bold">{r.plate}</span>
                                        <span className="text-xs text-slate-600">{r.driver ?? '—'}</span>
                                    </div>
                                </th>
                                <td className="num">{F(r.expected)}</td>
                                <td className="num">{F(r.adjusted)}</td>
                                <td className="num font-bold">{F(r.realized)}</td>
                                <td className={cx('num', r.gap < 0 ? 'text-red-700' : 'text-green-700')}>{signedF(r.gap)}</td>
                                <td className={cx('num font-extrabold', RATE_CLASS[toneOfRate(r.rate)])}>{pct(r.rate)}</td>
                                <td className="text-center text-[13px] tabular-nums">{['T', 'D', 'P', 'A', 'F'].map((k) => r.counts[k]).join(' · ')}</td>
                                <td className={cx('num', r.balance < 0 ? 'text-red-700' : 'text-green-700')}>{signedF(r.balance)}</td>
                            </tr>
                        ))}
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row">Flotte</th>
                            <td className="num">{F(fleet.expected)}</td>
                            <td className="num">{F(fleet.adjusted)}</td>
                            <td className="num">{F(fleet.realized)}</td>
                            <td className="num">{signedF(fleet.gap)}</td>
                            <td className="num">{pct(fleet.rate)}</td>
                            <td className="text-center text-[13px]">{['T', 'D', 'P', 'A', 'F'].map((k) => fleet.counts[k]).join(' · ')}</td>
                            <td>
                                <br />
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </Section>
        </>
    );
}
