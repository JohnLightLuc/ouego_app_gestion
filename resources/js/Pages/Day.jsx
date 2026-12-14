import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { Alert, Button, Drawer, Empty, Field, Input, Modal, MoneyInput, PageHeader, Pill, Section, Select, Tile, Tiles, cx } from '@/Components/ui';
import { F, dateFr, fmt, signedF } from '@/lib/format';
import { NewWeekButton } from './Budget';
import { ReceiptUpload } from './Office';

const CAT = { sable: 'Sable', gravier: 'Gravier', ciment_fer: 'Ciment et fer' };
const STATUS_TONE = { planned: 'blue', done: 'green', postponed: 'orange', cancelled: 'gray' };

export default function Day({ week, date, days, trips, allowances, expenses, balance, threshold, options }) {
    const [realizing, setRealizing] = useState(null);
    const [postponing, setPostponing] = useState(null);
    const [reassigning, setReassigning] = useState(null);
    const [offPlan, setOffPlan] = useState(false);

    if (!week) {
        return (
            <AppLayout title="Saisie de la journée">
                <Empty title="Aucune semaine en cours" action={<NewWeekButton />} />
            </AppLayout>
        );
    }

    const done = trips.filter((t) => t.status === 'done');
    const toReassign = trips.filter((t) => t.unavailable);
    const overruns = done.filter((t) => t.overrun_alert);

    return (
        <AppLayout title="Saisie de la journée">
            <PageHeader
                title={`Saisie de la journée · ${dateFr(date, true)}`}
                subtitle={`${week.code} · courses réalisées, forfaits et dépenses du jour`}
                actions={
                    week.spendable && (
                        <Button variant="secondary" onClick={() => setOffPlan(true)}>
                            + Course hors planning
                        </Button>
                    )
                }
            />

            <nav aria-label="Jours de la semaine" className="flex gap-1.5 overflow-x-auto">
                {days.map((d) => (
                    <button
                        key={d.date}
                        type="button"
                        onClick={() => router.get('/journee', { week: week.id, date: d.date }, { preserveScroll: true })}
                        aria-current={d.date === date ? 'date' : undefined}
                        className={cx('flex min-h-12 min-w-[104px] flex-col items-center justify-center rounded-xl border px-3 text-sm', d.date === date ? 'border-navy bg-navy text-white' : 'border-slate-200 bg-white text-slate-800 hover:bg-slate-50')}
                    >
                        <span className="font-bold">
                            {d.label}
                            {d.today && ' ·  auj.'}
                        </span>
                        <span className={cx('text-xs', d.date === date ? 'text-sky-100' : 'text-slate-500')}>{d.count} course(s)</span>
                    </button>
                ))}
            </nav>

            {!week.spendable && <Alert tone="orange" title="Saisie fermée">Les dépenses ne peuvent être saisies que sur une semaine validée et en cours (statut actuel : {week.status_label}).</Alert>}
            {toReassign.length > 0 && <Alert tone="red" title={`${toReassign.length} course(s) à réaffecter`}>{[...new Set(toReassign.map((t) => t.plate))].join(', ')} en panne ce jour : réaffectez les courses à un autre véhicule ou reportez-les.</Alert>}
            {overruns.length > 0 && <Alert tone="orange" title={`${overruns.length} dépassement(s) de plus de ${threshold} %`}>{overruns.map((t) => `${t.plate} (${signedF(t.actual - t.estimate)})`).join(' · ')}</Alert>}

            <Tiles>
                <Tile label="Fonds disponibles" value={F(balance.available)} sub="Reliquat + décaissements confirmés" />
                <Tile label="Dépensé aujourd'hui" value={F(balance.spent_today)} sub={`${done.length} course(s) réalisée(s)`} />
                <Tile label="Dépensé sur la semaine" value={F(balance.spent_total)} />
                <Tile label="Solde de caisse" value={signedF(balance.remaining)} valueClass={balance.remaining < 0 ? 'text-red-700' : 'text-green-700'} highlight />
            </Tiles>

            <Section title="Courses du jour" subtitle="Saisissez les frais réels et le carburant de chaque course réalisée" bodyClassName="overflow-x-auto">
                <table className="t min-w-[1000px]">
                    <thead>
                        <tr>
                            <th scope="col" style={{ width: '14%' }}>Véhicule</th>
                            <th scope="col" style={{ width: '24%' }}>Trajet</th>
                            <th scope="col" style={{ width: '14%' }}>Marchandise</th>
                            <th scope="col" className="num" style={{ width: '12%' }}>Estimé</th>
                            <th scope="col" className="num" style={{ width: '12%' }}>Réel</th>
                            <th scope="col" style={{ width: '10%' }}>Statut</th>
                            <th scope="col" style={{ width: '14%' }}>
                                <br />
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {trips.length === 0 && (
                            <tr>
                                <td colSpan={7} className="py-6 text-center text-sm text-slate-600">
                                    Aucune course ce jour.
                                </td>
                            </tr>
                        )}
                        {trips.map((t) => (
                            <tr key={t.id} className={cx(t.unavailable && 'bg-red-50/60', t.overrun_alert && 'bg-orange-50/60')}>
                                <th scope="row" className="font-normal">
                                    <div className="flex flex-col">
                                        <span className="font-bold">
                                            {t.plate} {t.time && <span className="font-normal text-slate-500">· {t.time}</span>}
                                        </span>
                                        <span className={cx('text-xs', t.unavailable ? 'font-semibold text-red-700' : 'text-slate-600')}>{t.unavailable ? 'En panne · à réaffecter' : t.driver ?? '—'}</span>
                                    </div>
                                </th>
                                <td>
                                    <div className="flex flex-col">
                                        <span className="font-semibold">
                                            {t.quarry ?? '—'} → {t.site ?? '—'}
                                        </span>
                                        <span className="text-xs text-slate-600">
                                            {t.client}
                                            {!t.planned && <strong className="text-orange-700"> · hors planning</strong>}
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <div className="flex flex-col">
                                        <span className="font-semibold">{t.goods}</span>
                                        <span className="text-xs text-slate-600">
                                            {fmt(t.quantity_delivered ?? t.quantity)} {t.unit}
                                            {t.delivery_note && ` · BL ${t.delivery_note}`}
                                        </span>
                                    </div>
                                </td>
                                <td className="num">{t.planned ? F(t.estimate) : '—'}</td>
                                <td className="num">
                                    {t.actual === null ? (
                                        '—'
                                    ) : (
                                        <div className="flex flex-col items-end">
                                            <strong>{F(t.actual)}</strong>
                                            {t.overrun !== null && <span className={cx('text-[11px] font-semibold', t.overrun_alert ? 'text-red-700' : 'text-slate-500')}>{t.overrun > 0 ? '+' : ''}{fmt(t.overrun)} %</span>}
                                        </div>
                                    )}
                                </td>
                                <td>
                                    <Pill tone={STATUS_TONE[t.status]}>{t.status_label}</Pill>
                                    {t.status_reason && <span className="mt-1 block text-[11px] text-slate-500">{t.status_reason}</span>}
                                </td>
                                <td className="text-right">
                                    {week.spendable && (
                                        <div className="flex flex-wrap justify-end gap-1.5">
                                            {t.status === 'planned' && t.unavailable && (
                                                <Button size="sm" variant="danger-outline" onClick={() => setReassigning(t)}>
                                                    Réaffecter
                                                </Button>
                                            )}
                                            {t.status === 'planned' && !t.unavailable && (
                                                <Button size="sm" onClick={() => setRealizing(t)}>
                                                    Saisir
                                                </Button>
                                            )}
                                            {t.status === 'done' && (
                                                <Button size="sm" variant="secondary" onClick={() => setRealizing(t)}>
                                                    Corriger
                                                </Button>
                                            )}
                                            {t.status === 'planned' && (
                                                <Button size="sm" variant="ghost" onClick={() => setPostponing(t)}>
                                                    Reporter
                                                </Button>
                                            )}
                                        </div>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Section>

            <div className="flex flex-wrap items-start gap-5">
                <Allowances week={week} date={date} allowances={allowances} />
                <BalanceLines lines={balance.lines} />
            </div>

            <div className="flex flex-wrap items-start gap-5">
                <Section title="Dépenses du jour" className="min-w-0 flex-[999_1_520px]" bodyClassName="px-5 py-1">
                    {expenses.length === 0 && <p className="py-4 text-sm text-slate-600">Aucune dépense saisie ce jour.</p>}
                    {expenses.map((e) => (
                        <div key={e.id} className="grid items-center gap-3 border-b border-slate-100 py-3 text-sm last:border-0" style={{ gridTemplateColumns: '1.6fr 1.2fr 110px 180px 70px' }}>
                            <span className="font-semibold">
                                {e.label}
                                {e.vehicle && <span className="font-normal text-slate-500"> · {e.vehicle}</span>}
                            </span>
                            <span className="text-[13px] text-slate-600">{e.line}</span>
                            <span className="text-right font-extrabold tabular-nums">{F(e.amount)}</span>
                            <div className="text-right">
                                {e.receipt ? (
                                    <a href={e.receipt} target="_blank" rel="noreferrer">
                                        <Pill tone="green">Justificatif joint</Pill>
                                    </a>
                                ) : e.waived ? (
                                    <Pill tone="gray">Dispensé</Pill>
                                ) : (
                                    <ReceiptUpload expenseId={e.id} />
                                )}
                            </div>
                            <div className="text-right">
                                {week.spendable && (
                                    <button type="button" className="text-xs font-bold text-red-700" onClick={() => router.delete(`/depenses/${e.id}`, { preserveScroll: true })}>
                                        Supprimer
                                    </button>
                                )}
                            </div>
                        </div>
                    ))}
                </Section>
                {week.spendable && <ExpenseForm week={week} date={date} options={options} />}
            </div>

            <RealizeDrawer trip={realizing} onClose={() => setRealizing(null)} options={options} />
            <PostponeModal trip={postponing} onClose={() => setPostponing(null)} />
            <ReassignModal trip={reassigning} onClose={() => setReassigning(null)} vehicles={options.vehicles} drivers={options.drivers} />
            <OffPlanDrawer open={offPlan} onClose={() => setOffPlan(false)} week={week} date={date} options={options} />
        </AppLayout>
    );
}

function Allowances({ week, date, allowances }) {
    return (
        <Section title="Forfaits approvisionnement" subtitle="Chauffeurs « recette » affectés à l'approvisionnement ce jour (RG-19)" className="min-w-0 flex-[1_1_420px]" bodyClassName="px-5 py-1">
            {allowances.length === 0 && <p className="py-4 text-sm text-slate-600">Aucun chauffeur « recette » sur l'approvisionnement ce jour.</p>}
            {allowances.map((a) => (
                <div key={a.driver_id} className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 py-3 text-sm last:border-0">
                    <div className="flex flex-col">
                        <span className="font-semibold">
                            {a.driver} · {a.vehicle}
                        </span>
                        <span className="text-xs text-slate-600">
                            {a.trips} voyage(s) · proposé : {a.proposed_kind === 'full' ? 'journée' : 'demi-journée'} ({F(a.proposed_amount)})
                        </span>
                    </div>
                    {a.record ? (
                        <div className="flex items-center gap-2">
                            <Pill tone="green">
                                {a.record.kind === 'full' ? 'Journée' : 'Demi-journée'} · {F(a.record.amount)}
                            </Pill>
                            {week.spendable && (
                                <button type="button" className="text-xs font-bold text-red-700" onClick={() => router.delete(`/forfaits/${a.record.id}`, { preserveScroll: true })}>
                                    Annuler
                                </button>
                            )}
                        </div>
                    ) : (
                        week.spendable && (
                            <div className="flex gap-1.5">
                                {['full', 'half'].map((k) => (
                                    <Button key={k} size="sm" variant={k === a.proposed_kind ? 'primary' : 'secondary'} onClick={() => router.post(`/journee/${week.id}/forfaits`, { driver_id: a.driver_id, date, kind: k, trips_count: a.trips }, { preserveScroll: true })}>
                                        {k === 'full' ? 'Journée' : 'Demi-journée'}
                                    </Button>
                                ))}
                            </div>
                        )
                    )}
                </div>
            ))}
        </Section>
    );
}

function BalanceLines({ lines }) {
    return (
        <Section title="Consommation par rubrique" className="min-w-0 flex-[1_1_380px]" bodyClassName="px-5 py-1">
            {lines.map((l) => (
                <div key={l.id} className="flex justify-between gap-2 border-b border-slate-100 py-2.5 text-sm last:border-0">
                    <span className="font-semibold">{l.label}</span>
                    <span className="text-slate-600">
                        <strong className={l.reliquat < 0 ? 'text-red-700' : 'text-slate-900'}>{F(l.spent)}</strong> / {F(l.validated ?? 0)}
                    </span>
                </div>
            ))}
        </Section>
    );
}

function feeRows(feeTypes, existing) {
    if (existing?.length) return existing.map((f) => ({ label: f.label, amount: f.amount }));
    return feeTypes.map((f) => ({ label: f.label, amount: f.default_amount ?? 0 }));
}

function ActualFields({ form, standard, unit }) {
    const fees = form.data.fees;
    const totalFees = fees.reduce((a, f) => a + (Number(f.amount) || 0), 0);
    const fuelDiffers = Number(form.data.fuel) !== Number(standard);
    return (
        <>
            <fieldset className="flex flex-col gap-2">
                <legend className="mb-1 text-[13px] font-semibold text-slate-600">Frais de route réels</legend>
                {fees.map((f, i) => (
                    <div key={i} className="grid grid-cols-[1fr_150px_36px] items-center gap-2">
                        <Input aria-label="Libellé du frais" value={f.label} onChange={(e) => form.setData('fees', fees.map((x, j) => (j === i ? { ...x, label: e.target.value } : x)))} className="min-h-10" />
                        <MoneyInput aria-label={`Montant ${f.label}`} value={f.amount} onChange={(v) => form.setData('fees', fees.map((x, j) => (j === i ? { ...x, amount: v || 0 } : x)))} className="min-h-10" />
                        <button type="button" aria-label={`Retirer ${f.label}`} className="text-lg font-bold text-slate-400 hover:text-red-700" onClick={() => form.setData('fees', fees.filter((_, j) => j !== i))}>
                            ×
                        </button>
                    </div>
                ))}
                <button type="button" className="self-start text-xs font-bold text-navy" onClick={() => form.setData('fees', [...fees, { label: 'Autre frais', amount: 0 }])}>
                    + Ajouter un frais
                </button>
            </fieldset>
            <div className="grid grid-cols-2 gap-3">
                <Field label="Carburant" htmlFor="r-fuel" help={`Forfait standard : ${F(standard)}`} error={form.errors.fuel}>
                    <MoneyInput id="r-fuel" value={form.data.fuel} onChange={(v) => form.setData('fuel', v || 0)} />
                </Field>
                <Field label={`Quantité livrée (${unit})`} htmlFor="r-qty" error={form.errors.quantity_delivered}>
                    <Input id="r-qty" inputMode="decimal" value={form.data.quantity_delivered ?? ''} onChange={(e) => form.setData('quantity_delivered', e.target.value)} />
                </Field>
            </div>
            {fuelDiffers && (
                <Field label="Motif de l'écart carburant (obligatoire)" htmlFor="r-reason" error={form.errors.fuel_reason}>
                    <Input id="r-reason" value={form.data.fuel_reason ?? ''} onChange={(e) => form.setData('fuel_reason', e.target.value)} placeholder="Ex. : détour, chantier éloigné" />
                </Field>
            )}
            <div className="grid grid-cols-2 gap-3">
                <Field label="N° bon de livraison" htmlFor="r-bl">
                    <Input id="r-bl" value={form.data.delivery_note ?? ''} onChange={(e) => form.setData('delivery_note', e.target.value)} />
                </Field>
                <Field label="Justificatif (facultatif)" htmlFor="r-file" error={form.errors.receipt}>
                    <input id="r-file" type="file" accept=".jpg,.jpeg,.png,.pdf" onChange={(e) => form.setData('receipt', e.target.files[0])} className="text-sm" />
                </Field>
            </div>
            <div className="flex justify-between rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-3 text-[15px]">
                <span className="font-bold">Coût réel</span>
                <strong>
                    {F(totalFees + (Number(form.data.fuel) || 0))} <span className="text-xs font-normal text-slate-600">(frais {fmt(totalFees)} + carburant {fmt(form.data.fuel || 0)})</span>
                </strong>
            </div>
        </>
    );
}

// « fees » doit toujours être présent côté serveur : on envoie au moins une ligne (à 0 si besoin).
const withFees = (d) => ({ ...d, fees: d.fees.length ? d.fees : [{ label: 'Aucun frais', amount: 0 }] });

function RealizeDrawer({ trip, onClose, options }) {
    const form = useForm({ fees: [], fuel: 0, fuel_reason: '', quantity_delivered: '', delivery_note: '', receipt: null });
    useEffect(() => {
        if (trip) {
            form.setData({
                fees: feeRows(options.feeTypes, trip.fees),
                fuel: trip.fuel ?? trip.fuel_standard,
                fuel_reason: trip.fuel_reason ?? '',
                quantity_delivered: trip.quantity_delivered ?? trip.quantity,
                delivery_note: trip.delivery_note ?? '',
                receipt: null,
            });
            form.clearErrors();
        }
    }, [trip?.id]);
    if (!trip) return null;
    const submit = () => form.transform(withFees).post(`/courses/${trip.id}/realiser`, { forceFormData: true, preserveScroll: true, onSuccess: onClose });

    return (
        <Drawer
            open={!!trip}
            onClose={onClose}
            title={`${trip.status === 'done' ? 'Corriger' : 'Saisir'} la course · ${trip.plate}`}
            subtitle={`${trip.quarry ?? '—'} → ${trip.site ?? '—'} · ${trip.goods} · estimé ${F(trip.estimate)}`}
            footer={
                <>
                    <Button variant="secondary" onClick={onClose}>
                        Annuler
                    </Button>
                    <Button onClick={submit} disabled={form.processing}>
                        Enregistrer la course
                    </Button>
                </>
            }
        >
            <ActualFields form={form} standard={trip.fuel_standard} unit={trip.unit} />
        </Drawer>
    );
}

function OffPlanDrawer({ open, onClose, week, date, options }) {
    const form = useForm({ date, vehicle_id: '', driver_id: '', quarry_id: '', site_id: '', goods_id: '', quantity: '', fees: [], fuel: 0, fuel_reason: '', quantity_delivered: '', delivery_note: '', receipt: null });
    const goods = options.goods.find((g) => String(g.id) === String(form.data.goods_id));
    const standard = goods ? options.fuel[goods.fuel_category] : 0;
    useEffect(() => {
        if (open) {
            const v = options.vehicles.find((x) => x.available);
            const g = options.goods[0];
            form.setData({ ...form.data, date, vehicle_id: v?.id ?? '', driver_id: v?.driver_id ?? '', goods_id: g?.id ?? '', fees: feeRows(options.feeTypes), fuel: g ? options.fuel[g.fuel_category] : 0 });
        }
    }, [open]);
    const submit = () =>
        form
            .transform((d) => withFees({ ...d, driver_id: d.driver_id || '', quarry_id: d.quarry_id || '', site_id: d.site_id || '', quantity_delivered: d.quantity_delivered || d.quantity }))
            .post(`/journee/${week.id}/hors-planning`, { forceFormData: true, preserveScroll: true, onSuccess: onClose });

    return (
        <Drawer
            open={open}
            onClose={onClose}
            title="Course hors planning"
            subtitle={`${dateFr(date, true)} · imputée aux approvisionnements et marquée « hors planning »`}
            footer={
                <>
                    <Button variant="secondary" onClick={onClose}>
                        Annuler
                    </Button>
                    <Button onClick={submit} disabled={form.processing}>
                        Enregistrer
                    </Button>
                </>
            }
        >
            <div className="grid grid-cols-2 gap-3">
                <Field label="Véhicule" htmlFor="o-v" error={form.errors.vehicle_id}>
                    <Select
                        id="o-v"
                        value={form.data.vehicle_id}
                        onChange={(e) => {
                            const v = options.vehicles.find((x) => String(x.id) === e.target.value);
                            form.setData({ ...form.data, vehicle_id: e.target.value, driver_id: v?.driver_id ?? '' });
                        }}
                    >
                        {options.vehicles.map((v) => (
                            <option key={v.id} value={v.id} disabled={!v.available}>
                                {v.plate}
                                {!v.available ? ' · en panne' : ''}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Chauffeur" htmlFor="o-d">
                    <Select id="o-d" value={form.data.driver_id ?? ''} onChange={(e) => form.setData('driver_id', e.target.value)}>
                        <option value="">—</option>
                        {options.drivers.map((d) => (
                            <option key={d.id} value={d.id}>
                                {d.name}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Carrière" htmlFor="o-q">
                    <Select id="o-q" value={form.data.quarry_id} onChange={(e) => form.setData('quarry_id', e.target.value)}>
                        <option value="">—</option>
                        {options.quarries.map((q) => (
                            <option key={q.id} value={q.id}>
                                {q.name}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Chantier" htmlFor="o-s">
                    <Select id="o-s" value={form.data.site_id} onChange={(e) => form.setData('site_id', e.target.value)}>
                        <option value="">—</option>
                        {options.sites.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name} · {s.client}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Marchandise" htmlFor="o-g" error={form.errors.goods_id}>
                    <Select
                        id="o-g"
                        value={form.data.goods_id}
                        onChange={(e) => {
                            const g = options.goods.find((x) => String(x.id) === e.target.value);
                            form.setData({ ...form.data, goods_id: e.target.value, fuel: g ? options.fuel[g.fuel_category] : 0 });
                        }}
                    >
                        {options.goods.map((g) => (
                            <option key={g.id} value={g.id}>
                                {g.label} · {CAT[g.fuel_category]}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label={`Quantité chargée${goods ? ` (${goods.unit})` : ''}`} htmlFor="o-qty" error={form.errors.quantity}>
                    <Input id="o-qty" inputMode="decimal" value={form.data.quantity} onChange={(e) => form.setData('quantity', e.target.value)} />
                </Field>
            </div>
            <ActualFields form={form} standard={standard} unit={goods?.unit ?? ''} />
        </Drawer>
    );
}

function PostponeModal({ trip, onClose }) {
    const form = useForm({ status: 'postponed', status_reason: '' });
    if (!trip) return null;
    return (
        <Modal
            open={!!trip}
            onClose={onClose}
            title={`Reporter ou annuler · ${trip.plate}`}
            subtitle={`${trip.quarry ?? '—'} → ${trip.site ?? '—'}`}
            footer={
                <>
                    <Button variant="secondary" onClick={onClose}>
                        Retour
                    </Button>
                    <Button
                        disabled={!form.data.status_reason.trim() || form.processing}
                        onClick={() =>
                            form.post(`/courses/${trip.id}/reporter`, {
                                preserveScroll: true,
                                onSuccess: () => {
                                    form.reset();
                                    onClose();
                                },
                            })
                        }
                    >
                        Confirmer
                    </Button>
                </>
            }
        >
            <Field label="Action" htmlFor="p-s">
                <Select id="p-s" value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                    <option value="postponed">Reporter</option>
                    <option value="cancelled">Annuler</option>
                </Select>
            </Field>
            <Field label="Motif (obligatoire)" htmlFor="p-r" error={form.errors.status_reason}>
                <Input id="p-r" value={form.data.status_reason} onChange={(e) => form.setData('status_reason', e.target.value)} placeholder="Ex. : client absent, carrière fermée" />
            </Field>
        </Modal>
    );
}

function ReassignModal({ trip, onClose, vehicles, drivers }) {
    const available = vehicles.filter((v) => v.available && v.id !== trip?.vehicle_id);
    const form = useForm({ vehicle_id: '', driver_id: '' });
    useEffect(() => {
        if (trip) form.setData({ vehicle_id: available[0]?.id ?? '', driver_id: available[0]?.driver_id ?? '' });
    }, [trip?.id]);
    if (!trip) return null;
    return (
        <Modal
            open={!!trip}
            onClose={onClose}
            title={`Réaffecter la course de ${trip.plate}`}
            subtitle="Le véhicule d'origine est en panne ce jour (RG-04)"
            footer={
                <>
                    <Button variant="secondary" onClick={onClose}>
                        Annuler
                    </Button>
                    <Button disabled={!form.data.vehicle_id || form.processing} onClick={() => form.transform((d) => ({ ...d, driver_id: d.driver_id || null })).post(`/courses/${trip.id}/reaffecter`, { preserveScroll: true, onSuccess: onClose })}>
                        Réaffecter
                    </Button>
                </>
            }
        >
            {available.length === 0 ? (
                <Alert tone="orange">Aucun autre véhicule disponible ce jour : reportez la course.</Alert>
            ) : (
                <>
                    <Field label="Nouveau véhicule" htmlFor="ra-v">
                        <Select
                            id="ra-v"
                            value={form.data.vehicle_id}
                            onChange={(e) => {
                                const v = available.find((x) => String(x.id) === e.target.value);
                                form.setData({ vehicle_id: e.target.value, driver_id: v?.driver_id ?? '' });
                            }}
                        >
                            {available.map((v) => (
                                <option key={v.id} value={v.id}>
                                    {v.plate} · {v.driver ?? 'sans chauffeur'}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Chauffeur" htmlFor="ra-d">
                        <Select id="ra-d" value={form.data.driver_id ?? ''} onChange={(e) => form.setData('driver_id', e.target.value)}>
                            <option value="">Chauffeur du véhicule</option>
                            {drivers.map((d) => (
                                <option key={d.id} value={d.id}>
                                    {d.name}
                                </option>
                            ))}
                        </Select>
                    </Field>
                </>
            )}
        </Modal>
    );
}

function ExpenseForm({ week, date, options }) {
    const lines = options.lines.filter((l) => l.category !== 'appro');
    const form = useForm({ budget_line_id: lines[0]?.id ?? '', date, label: '', amount: '', vehicle_id: '', office_need_id: '', receipt: null });
    useEffect(() => {
        form.setData('date', date);
    }, [date]);
    const line = lines.find((l) => String(l.id) === String(form.data.budget_line_id));
    const submit = (e) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, vehicle_id: d.vehicle_id || '', office_need_id: d.office_need_id || '' })).post(`/journee/${week.id}/depenses`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.reset('label', 'amount', 'vehicle_id', 'office_need_id', 'receipt'),
        });
    };
    return (
        <Section title="Saisir une dépense" className="min-w-0 flex-[1_1_340px]">
            <form onSubmit={submit} className="flex flex-col gap-3">
                <Field label="Rubrique" htmlFor="x-l" error={form.errors.budget_line_id}>
                    <Select id="x-l" value={form.data.budget_line_id} onChange={(e) => form.setData('budget_line_id', e.target.value)}>
                        {lines.map((l) => (
                            <option key={l.id} value={l.id}>
                                {l.label}
                            </option>
                        ))}
                    </Select>
                </Field>
                {line?.category === 'maintenance' && (
                    <Field label="Véhicule concerné" htmlFor="x-v">
                        <Select id="x-v" value={form.data.vehicle_id} onChange={(e) => form.setData('vehicle_id', e.target.value)}>
                            <option value="">—</option>
                            {options.vehicles.map((v) => (
                                <option key={v.id} value={v.id}>
                                    {v.plate}
                                </option>
                            ))}
                        </Select>
                    </Field>
                )}
                {line?.category === 'bureau' && (
                    <Field label="Besoin rattaché" htmlFor="x-n">
                        <Select id="x-n" value={form.data.office_need_id} onChange={(e) => form.setData('office_need_id', e.target.value)}>
                            <option value="">Dépense non prévue</option>
                            {options.needs.map((n) => (
                                <option key={n.id} value={n.id}>
                                    {n.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                )}
                <Field label="Libellé" htmlFor="x-lb" error={form.errors.label}>
                    <Input id="x-lb" value={form.data.label} onChange={(e) => form.setData('label', e.target.value)} />
                </Field>
                <Field label="Montant" htmlFor="x-a" error={form.errors.amount}>
                    <MoneyInput id="x-a" value={form.data.amount} onChange={(v) => form.setData('amount', v)} />
                </Field>
                <Field label="Justificatif" htmlFor="x-r" error={form.errors.receipt} help="Peut être joint plus tard, avant la clôture">
                    <input id="x-r" type="file" accept=".jpg,.jpeg,.png,.pdf" onChange={(e) => form.setData('receipt', e.target.files[0])} className="text-sm" />
                </Field>
                <Button type="submit" disabled={form.processing || !lines.length}>
                    Enregistrer la dépense
                </Button>
            </form>
        </Section>
    );
}
