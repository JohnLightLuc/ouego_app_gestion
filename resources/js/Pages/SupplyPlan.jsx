import { router, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { Alert, Button, Empty, Field, Input, Modal, MoneyInput, PageHeader, Pill, Section, Segmented, Select, Tile, Tiles, cx } from '@/Components/ui';
import { F, dateFr, fmt } from '@/lib/format';
import { NewWeekButton } from './Budget';

const CAT = { sable: 'Sable', gravier: 'Gravier', ciment_fer: 'Ciment et fer' };

export default function SupplyPlan({ week, days, vehicles, trips, totals, options }) {
    const [view, setView] = useState('calendar');
    const [filter, setFilter] = useState(null);
    const [adding, setAdding] = useState(null);
    const [misc, setMisc] = useState(totals?.misc ?? 0);

    if (!week) {
        return (
            <AppLayout title="Annexe d'approvisionnement">
                <Empty title="Aucune semaine" action={<NewWeekButton />} />
            </AppLayout>
        );
    }

    const conflicts = trips.filter((t) => t.conflict && t.status === 'planned');
    const shown = trips.filter((t) => !filter || (t.vehicle_id === filter.vehicle && t.date === filter.date));

    return (
        <AppLayout title="Annexe d'approvisionnement">
            <PageHeader
                title={`Annexe d'approvisionnement · ${week.code}`}
                subtitle="Courses prévues de la semaine · le total alimente la rubrique Approvisionnements du budget"
                actions={
                    week.editable && (
                        <>
                            {week.budget_editable && (
                                <Button variant="secondary" onClick={() => router.post(`/annexe-approvisionnement/${week.id}/dupliquer`, {}, { preserveScroll: true })}>
                                    Dupliquer la semaine précédente
                                </Button>
                            )}
                            <Button onClick={() => setAdding({ date: days[0].date })}>+ Ajouter des courses</Button>
                        </>
                    )
                }
            />

            {!week.budget_editable && (
                <Alert tone="blue" title="Budget déjà soumis">
                    Les courses ajoutées maintenant complètent la planification, sans changer le montant validé.
                </Alert>
            )}
            {conflicts.length > 0 && (
                <Alert tone="red" title={`${conflicts.length} course(s) en conflit`}>
                    {[...new Set(conflicts.map((c) => `${c.plate} le ${dateFr(c.date)} : ${c.conflict}`))].join(' · ')}
                </Alert>
            )}

            <Tiles>
                <Tile label="Courses prévues" value={trips.length} sub={Object.entries(totals.by_category).map(([k, n]) => `${CAT[k]} ${n}`).join(' · ')} />
                <Tile label="Coûts estimés des courses" value={F(totals.estimated)} sub="Frais de route + carburant" />
                <Tile label="Forfaits approvisionnement" value={F(totals.allowances)} sub={`${totals.allowance_forecast.length} journée(s) de chauffeurs recette`} />
                <div className="flex flex-col gap-1.5 rounded-2xl border border-slate-200 bg-white px-[18px] py-4">
                    <label htmlFor="misc" className="text-[13px] font-semibold text-slate-600">
                        Divers / imprévus
                    </label>
                    <MoneyInput
                        id="misc"
                        value={misc}
                        onChange={setMisc}
                        disabled={!week.budget_editable}
                        onBlur={() => misc !== totals.misc && router.patch(`/annexe-approvisionnement/${week.id}/divers`, { supply_misc_amount: misc || 0 }, { preserveScroll: true })}
                        className="min-h-10 text-lg font-extrabold"
                    />
                </div>
                <Tile label="Total de l'annexe" value={F(totals.total)} sub="Courses + forfaits + divers" highlight />
            </Tiles>

            <Section
                title="Planification de la semaine"
                actions={
                    <Segmented
                        label="Vue"
                        value={view}
                        onChange={(v) => {
                            setView(v);
                            if (v === 'calendar') setFilter(null);
                        }}
                        options={[
                            { value: 'calendar', label: 'Calendrier' },
                            { value: 'list', label: 'Liste des courses' },
                        ]}
                    />
                }
                bodyClassName="overflow-x-auto"
            >
                {view === 'calendar' ? (
                    <Calendar
                        days={days}
                        vehicles={vehicles}
                        trips={trips}
                        onOpen={(vehicle, date) => {
                            setFilter({ vehicle, date });
                            setView('list');
                        }}
                    />
                ) : (
                    <TripList trips={shown} filter={filter} vehicles={vehicles} onClear={() => setFilter(null)} editable={week.editable} />
                )}
            </Section>

            {totals.allowance_forecast.length > 0 && (
                <Section title="Forfaits approvisionnement prévus (chauffeurs « recette »)" subtitle="Journée complète à partir du seuil de voyages, demi-journée en dessous (RG-19)" bodyClassName="px-5 py-2">
                    {totals.allowance_forecast.map((a, i) => (
                        <div key={i} className="flex justify-between gap-2 border-b border-slate-100 py-2 text-sm last:border-0">
                            <span>
                                {a.driver} · {a.vehicle} · {dateFr(a.date, true)} · {a.trips} voyage(s)
                            </span>
                            <strong>
                                {F(a.amount)} · {a.kind === 'full' ? 'journée' : 'demi-journée'}
                            </strong>
                        </div>
                    ))}
                </Section>
            )}

            <AddTrips open={!!adding} initial={adding} onClose={() => setAdding(null)} week={week} days={days} vehicles={vehicles} options={options} />
        </AppLayout>
    );
}

function Calendar({ days, vehicles, trips, onOpen }) {
    const cell = useMemo(() => {
        const map = {};
        trips.forEach((t) => {
            const k = `${t.vehicle_id}|${t.date}`;
            map[k] = map[k] || { n: 0, cost: 0 };
            map[k].n++;
            map[k].cost += t.cost;
        });
        return map;
    }, [trips]);

    return (
        <table className="t min-w-[960px]">
            <thead>
                <tr>
                    <th scope="col" style={{ width: '18%' }}>Véhicule · chauffeur</th>
                    {days.map((d) => (
                        <th key={d.date} scope="col" className="text-center" style={{ width: '12%' }}>
                            {d.label}
                        </th>
                    ))}
                    <th scope="col" className="num" style={{ width: '10%' }}>Total</th>
                </tr>
            </thead>
            <tbody>
                {vehicles.map((v) => {
                    let n = 0;
                    let cost = 0;
                    return (
                        <tr key={v.id}>
                            <th scope="row" className="font-normal">
                                <div className="flex flex-col">
                                    <span className="font-bold">{v.plate}</span>
                                    <span className="text-xs text-slate-600">
                                        {v.driver ?? '—'} · {v.mode === 'appro' ? 'appro' : 'recette'}
                                    </span>
                                </div>
                            </th>
                            {days.map((d) => {
                                const c = cell[`${v.id}|${d.date}`];
                                const down = v.unavailable.includes(d.date);
                                if (c) {
                                    n += c.n;
                                    cost += c.cost;
                                }
                                const tone = down ? (c ? 'border-red-700 bg-red-100 text-red-900' : 'border-dashed border-red-300 bg-red-50 text-red-700') : c?.n > 3 ? 'border-orange-300 bg-orange-100 text-orange-800' : c ? 'border-sky-200 bg-navy-50 text-navy' : 'border-dashed border-slate-200 bg-white text-slate-400';
                                return (
                                    <td key={d.date} className="px-1.5 py-1.5">
                                        <button type="button" onClick={() => onOpen(v.id, d.date)} aria-label={`${v.plate}, ${d.label} : ${c ? c.n + ' courses' : 'aucune course'}${down ? ', véhicule en panne' : ''}`} className={cx('flex min-h-[52px] w-full flex-col items-center justify-center gap-0.5 rounded-[10px] border', tone)}>
                                            <span className="text-[13px] font-extrabold">{down ? (c ? `${c.n} · conflit` : 'Panne') : c ? `${c.n} course${c.n > 1 ? 's' : ''}` : '—'}</span>
                                            {c && <span className="text-[11px] font-semibold">{F(c.cost)}</span>}
                                        </button>
                                    </td>
                                );
                            })}
                            <td className="num">
                                <div className="flex flex-col items-end">
                                    <strong>{n} courses</strong>
                                    <span className="text-xs text-slate-600">{F(cost)}</span>
                                </div>
                            </td>
                        </tr>
                    );
                })}
            </tbody>
        </table>
    );
}

function TripList({ trips, filter, vehicles, onClear, editable }) {
    return (
        <>
            {filter && (
                <div className="flex items-center gap-2.5 bg-navy-50/50 px-5 py-2.5 text-[13px]">
                    <span>
                        Filtre : <strong>{vehicles.find((v) => v.id === filter.vehicle)?.plate} · {dateFr(filter.date, true)}</strong>
                    </span>
                    <button type="button" className="font-bold text-navy underline" onClick={onClear}>
                        Tout afficher
                    </button>
                </div>
            )}
            <table className="t min-w-[960px]">
                <thead>
                    <tr>
                        <th scope="col" style={{ width: '12%' }}>Jour</th>
                        <th scope="col" style={{ width: '14%' }}>Véhicule</th>
                        <th scope="col" style={{ width: '28%' }}>Trajet · client</th>
                        <th scope="col" style={{ width: '16%' }}>Marchandise</th>
                        <th scope="col" className="num" style={{ width: '14%' }}>Coût estimé</th>
                        <th scope="col" style={{ width: '8%' }}>Statut</th>
                        <th scope="col" style={{ width: '8%' }}>
                            <br />
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {trips.length === 0 && (
                        <tr>
                            <td colSpan={7} className="py-6 text-center text-sm text-slate-600">
                                Aucune course.
                            </td>
                        </tr>
                    )}
                    {trips.map((t) => (
                        <tr key={t.id} className={t.conflict ? 'bg-red-50/60' : undefined}>
                            <td className="font-bold">
                                {dateFr(t.date).slice(0, 5)}
                                {t.time && <span className="block text-xs font-normal text-slate-600">{t.time}</span>}
                            </td>
                            <td>
                                <div className="flex flex-col">
                                    <span className="font-bold">{t.plate}</span>
                                    <span className={cx('text-xs', t.conflict ? 'font-semibold text-red-700' : 'text-slate-600')}>{t.conflict ?? t.driver}</span>
                                </div>
                            </td>
                            <td>
                                <div className="flex flex-col">
                                    <span className="font-semibold">
                                        {t.quarry ?? '—'} → {t.site ?? '—'}
                                    </span>
                                    <span className="text-xs text-slate-600">{t.client}</span>
                                </div>
                            </td>
                            <td>
                                <div className="flex flex-col">
                                    <span className="font-semibold">{t.goods}</span>
                                    <span className="text-xs text-slate-600">
                                        {fmt(t.quantity)} {t.unit} · {CAT[t.category]}
                                    </span>
                                </div>
                            </td>
                            <td className="num">
                                <div className="flex flex-col items-end">
                                    <strong>{F(t.cost)}</strong>
                                    <span className="text-[11px] text-slate-600">
                                        frais {fmt(t.est_fees)} + carb. {fmt(t.est_fuel)}
                                    </span>
                                </div>
                            </td>
                            <td>
                                <Pill tone={t.status === 'planned' ? 'blue' : t.status === 'done' ? 'green' : 'gray'}>{{ planned: 'Prévue', done: 'Réalisée', postponed: 'Reportée', cancelled: 'Annulée' }[t.status]}</Pill>
                            </td>
                            <td className="text-right">
                                {editable && t.status === 'planned' && (
                                    <button type="button" className="text-xs font-bold text-red-700" onClick={() => router.delete(`/courses/${t.id}`, { preserveScroll: true })}>
                                        Supprimer
                                    </button>
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </>
    );
}

function AddTrips({ open, initial, onClose, week, days, vehicles, options }) {
    const form = useForm({ date: '', time: '', vehicle_id: '', driver_id: '', quarry_id: '', site_id: '', goods_id: '', quantity: '', est_fees: '', count: 1 });
    useEffect(() => {
        if (open) {
            form.setData({ ...form.data, date: initial.date, vehicle_id: vehicles[0]?.id ?? '', driver_id: vehicles[0]?.driver_id ?? '', goods_id: options.goods[0]?.id ?? '' });
        }
    }, [open]);

    const goods = options.goods.find((g) => String(g.id) === String(form.data.goods_id));
    const route = options.routes.find((r) => String(r.quarry_id) === String(form.data.quarry_id) && String(r.site_id) === String(form.data.site_id));
    const fees = form.data.est_fees === '' ? (route?.fees ?? 0) : form.data.est_fees;
    const fuel = goods ? options.fuel[goods.fuel_category] : 0;
    const vehicle = vehicles.find((v) => String(v.id) === String(form.data.vehicle_id));
    const down = vehicle?.unavailable.includes(form.data.date);

    const submit = () =>
        form.transform((d) => ({ ...d, est_fees: fees, driver_id: d.driver_id || null, quarry_id: d.quarry_id || null, site_id: d.site_id || null, time: d.time || null })).post(`/annexe-approvisionnement/${week.id}/courses`, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onClose();
            },
        });

    return (
        <Modal
            open={open}
            onClose={onClose}
            title="Ajouter des courses identiques"
            subtitle="Le forfait carburant se pré-remplit selon la catégorie du produit (RG-06)"
            wide
            footer={
                <>
                    <Button variant="secondary" onClick={onClose}>
                        Annuler
                    </Button>
                    <Button onClick={submit} disabled={form.processing || down}>
                        Ajouter {form.data.count > 1 ? `${form.data.count} courses` : 'la course'}
                    </Button>
                </>
            }
        >
            <div className="grid grid-cols-2 gap-3">
                <Field label="Jour" htmlFor="a-date" error={form.errors.date}>
                    <Select id="a-date" value={form.data.date} onChange={(e) => form.setData('date', e.target.value)}>
                        {days.map((d) => (
                            <option key={d.date} value={d.date}>
                                {d.label}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Nombre de courses" htmlFor="a-count" error={form.errors.count}>
                    <Input id="a-count" type="number" min={1} max={30} value={form.data.count} onChange={(e) => form.setData('count', Number(e.target.value))} />
                </Field>
                <Field label="Véhicule" htmlFor="a-veh" error={form.errors.vehicle_id}>
                    <Select
                        id="a-veh"
                        value={form.data.vehicle_id}
                        onChange={(e) => {
                            const v = vehicles.find((x) => String(x.id) === e.target.value);
                            form.setData({ ...form.data, vehicle_id: e.target.value, driver_id: v?.driver_id ?? '' });
                        }}
                    >
                        {vehicles.map((v) => (
                            <option key={v.id} value={v.id}>
                                {v.plate} · {v.mode === 'appro' ? 'appro' : 'recette'}
                                {v.unavailable.includes(form.data.date) ? ' · en panne ce jour' : ''}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Chauffeur" htmlFor="a-drv">
                    <Select id="a-drv" value={form.data.driver_id ?? ''} onChange={(e) => form.setData('driver_id', e.target.value)}>
                        <option value="">—</option>
                        {options.drivers.map((d) => (
                            <option key={d.id} value={d.id}>
                                {d.name}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Carrière" htmlFor="a-q">
                    <Select id="a-q" value={form.data.quarry_id} onChange={(e) => form.setData({ ...form.data, quarry_id: e.target.value, est_fees: '' })}>
                        <option value="">—</option>
                        {options.quarries.map((q) => (
                            <option key={q.id} value={q.id}>
                                {q.name}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Chantier · client" htmlFor="a-s">
                    <Select id="a-s" value={form.data.site_id} onChange={(e) => form.setData({ ...form.data, site_id: e.target.value, est_fees: '' })}>
                        <option value="">—</option>
                        {options.sites.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name} · {s.client}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Marchandise" htmlFor="a-g" error={form.errors.goods_id}>
                    <Select id="a-g" value={form.data.goods_id} onChange={(e) => form.setData('goods_id', e.target.value)}>
                        {options.goods.map((g) => (
                            <option key={g.id} value={g.id}>
                                {g.label} · {CAT[g.fuel_category]}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label={`Quantité${goods ? ` (${goods.unit})` : ''}`} htmlFor="a-qty" error={form.errors.quantity}>
                    <Input id="a-qty" inputMode="decimal" value={form.data.quantity} onChange={(e) => form.setData('quantity', e.target.value)} />
                </Field>
                <Field label="Heure (facultatif)" htmlFor="a-time">
                    <Input id="a-time" type="time" value={form.data.time} onChange={(e) => form.setData('time', e.target.value)} />
                </Field>
                <Field label="Frais de route estimés" htmlFor="a-fees" help={route ? 'Repris du modèle de trajet' : 'Aucun modèle pour ce trajet'}>
                    <MoneyInput id="a-fees" value={fees} onChange={(v) => form.setData('est_fees', v)} />
                </Field>
            </div>
            {down && <Alert tone="red">{vehicle.plate} est en panne ce jour-là : aucune course ne peut y être planifiée (RG-04).</Alert>}
            <div className="flex flex-col gap-1 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-3 text-[13px]">
                <div className="flex justify-between">
                    <span>Frais de route</span>
                    <strong>{F(fees || 0)}</strong>
                </div>
                <div className="flex justify-between">
                    <span>Forfait carburant {goods ? `(${CAT[goods.fuel_category]})` : ''}</span>
                    <strong>{F(fuel)}</strong>
                </div>
                <div className="flex justify-between border-t border-slate-200 pt-1.5 text-[15px]">
                    <span className="font-bold">Coût estimé total</span>
                    <strong>
                        {F(((fees || 0) + fuel) * (form.data.count || 1))} ({form.data.count || 1} × {fmt((fees || 0) + fuel)})
                    </strong>
                </div>
            </div>
        </Modal>
    );
}
