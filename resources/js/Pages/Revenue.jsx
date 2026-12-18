import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { Alert, Button, Empty, Field, Input, Modal, MoneyInput, PageHeader, Section, Select, Tile, Tiles, cx } from '@/Components/ui';
import { F, dateFr, fmt, pct, signedF, toneOfRate } from '@/lib/format';

const CELL_TONE = {
    T: 'border-green-200 bg-green-50 text-green-800',
    D: 'border-sky-200 bg-sky-50 text-sky-800',
    P: 'border-red-200 bg-red-50 text-red-800',
    A: 'border-orange-200 bg-orange-50 text-orange-800',
    F: 'border-slate-200 bg-slate-100 text-slate-600',
};
const RATE_CLASS = { green: 'text-green-700', orange: 'text-orange-700', red: 'text-red-700' };

const isRental = (row) => row.mode === 'location';
/** Montant d'une journée : tarif du contrat pour un véhicule en location, objectif journalier sinon. */
const dayRate = (row) => (isRental(row) && row.rental_daily_rate ? row.rental_daily_rate : row.daily);
const defaultAmount = (row, status) => (status === 'T' ? dayRate(row) : status === 'D' ? Math.round(dayRate(row) / 2) : 0);

export default function Revenue({ week, grid, statuses, paymentModes, clients }) {
    const [editing, setEditing] = useState(null);
    if (!week) {
        return (
            <AppLayout title="Recettes des camions">
                <Empty title="Aucune semaine" />
            </AppLayout>
        );
    }
    const { rows, days, day_totals: dayTotals, fleet, coefficients } = grid;

    return (
        <AppLayout title="Recettes des camions">
            <PageHeader title={`Recettes des camions · ${week.code}`} subtitle="Saisie quotidienne du statut et du versement de chaque camion · objectif ajusté = attendu ÷ 6 × coefficient du jour" />

            {fleet.missing_today > 0 && <Alert tone="orange" title={`${fleet.missing_today} camion(s) sans saisie aujourd'hui`}>Cliquez sur une case pour enregistrer le statut et le versement.</Alert>}

            <Tiles>
                <Tile label="Objectif attendu" value={F(fleet.expected)} sub="Somme des objectifs hebdomadaires" />
                <Tile label="Objectif ajusté" value={F(fleet.adjusted)} sub="Selon les statuts saisis" />
                <Tile label="Réalisé" value={F(fleet.realized)} sub={`Écart ${signedF(fleet.gap)}`} />
                <Tile label="Taux de réalisation" value={pct(fleet.rate)} valueClass={RATE_CLASS[toneOfRate(fleet.rate)]} sub={`${fleet.unset} journée(s)-camion non saisie(s)`} highlight />
            </Tiles>

            <Section
                title="Grille de la semaine"
                actions={
                    <div className="flex flex-wrap gap-2 text-xs">
                        {Object.entries(statuses).map(([k, v]) => (
                            <span key={k} className={cx('rounded-md border px-2 py-1 font-semibold', CELL_TONE[k])}>
                                {k} · {v} ({coefficients[k]}{k === 'P' && coefficients.P !== 0 && rows.some(isRental) ? ' · 0 en location' : ''})
                            </span>
                        ))}
                    </div>
                }
                bodyClassName="overflow-x-auto"
            >
                <table className="t min-w-[1180px]">
                    <thead>
                        <tr>
                            <th scope="col" style={{ width: '14%' }}>Camion</th>
                            <th scope="col" className="num" style={{ width: '10%' }}>Attendu</th>
                            {days.map((d) => (
                                <th key={d.date} scope="col" className={cx('text-center', d.today && 'text-navy')} style={{ width: '8.5%' }}>
                                    {d.label}
                                </th>
                            ))}
                            <th scope="col" className="num" style={{ width: '10%' }}>Ajusté / réalisé</th>
                            <th scope="col" className="num" style={{ width: '8%' }}>Taux</th>
                            <th scope="col" className="num" style={{ width: '9%' }}>Solde chauffeur</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((r) => (
                            <tr key={r.vehicle_id}>
                                <th scope="row" className="font-normal">
                                    <div className="flex flex-col">
                                        <span className="font-bold">{r.plate}</span>
                                        <span className="text-xs text-slate-600">{r.driver ?? '—'}</span>
                                        {isRental(r) && (
                                            <span className="text-xs font-semibold text-navy">
                                                Location · {r.rental_client ?? '—'} · {F(r.rental_daily_rate)} / j
                                            </span>
                                        )}
                                    </div>
                                </th>
                                <td className="num">
                                    <TargetInput row={r} editable={week.editable} />
                                </td>
                                {r.cells.map((c) => (
                                    <td key={c.date} className="px-1 py-1.5">
                                        <button
                                            type="button"
                                            disabled={c.locked || !week.editable}
                                            onClick={() => setEditing({ row: r, cell: c })}
                                            aria-label={`${r.plate}, ${dateFr(c.date, true)} : ${c.status ? statuses[c.status] + ', ' + F(c.amount) : c.locked ? 'jour à venir' : 'non saisi'}`}
                                            className={cx(
                                                'flex min-h-[52px] w-full flex-col items-center justify-center rounded-[10px] border text-center',
                                                c.status ? CELL_TONE[c.status] : c.locked ? 'border-slate-100 bg-slate-50 text-slate-300' : 'border-dashed border-slate-300 bg-white text-slate-400 hover:border-navy',
                                            )}
                                        >
                                            <span className="text-[13px] font-extrabold">{c.status ?? (c.suggested ? `${c.suggested} ?` : '—')}</span>
                                            {c.status && !['A', 'F'].includes(c.status) && <span className="text-[11px] font-semibold">{fmt(c.amount)}</span>}
                                            {c.status === 'A' && c.client && <span className="max-w-full truncate px-1 text-[10px]">{c.client}</span>}
                                        </button>
                                    </td>
                                ))}
                                <td className="num">
                                    <div className="flex flex-col items-end">
                                        <strong>{F(r.realized)}</strong>
                                        <span className="text-xs text-slate-600">sur {F(r.adjusted)}</span>
                                    </div>
                                </td>
                                <td className={cx('num font-extrabold', RATE_CLASS[toneOfRate(r.rate)])}>{pct(r.rate)}</td>
                                <td className={cx('num font-semibold', r.balance < 0 ? 'text-red-700' : 'text-green-700')}>{signedF(r.balance)}</td>
                            </tr>
                        ))}
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row">Total flotte</th>
                            <td className="num">{F(fleet.expected)}</td>
                            {dayTotals.map((t, i) => (
                                <td key={i} className="text-center text-xs font-bold">
                                    {t ? fmt(t) : '—'}
                                </td>
                            ))}
                            <td className="num">{F(fleet.realized)}</td>
                            <td className={cx('num', RATE_CLASS[toneOfRate(fleet.rate)])}>{pct(fleet.rate)}</td>
                            <td>
                                <br />
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </Section>

            <CellModal editing={editing} onClose={() => setEditing(null)} week={week} statuses={statuses} paymentModes={paymentModes} clients={clients} />
        </AppLayout>
    );
}

function TargetInput({ row, editable }) {
    const [value, setValue] = useState(row.expected);
    useEffect(() => setValue(row.expected), [row.expected]);
    if (!editable) return F(row.expected);
    return (
        <MoneyInput
            aria-label={`Objectif attendu ${row.plate}`}
            value={value}
            onChange={setValue}
            onBlur={() => value !== row.expected && router.patch(`/objectifs/${row.target_id}`, { expected_amount: value || 0 }, { preserveScroll: true })}
            className="ml-auto min-h-9 w-28 text-right"
        />
    );
}

function CellModal({ editing, onClose, week, statuses, paymentModes, clients }) {
    const form = useForm({ vehicle_id: '', date: '', status: 'T', amount: '', payment_mode: paymentModes[0], client_id: '', note: '' });
    useEffect(() => {
        if (editing) {
            const { row, cell } = editing;
            const status = cell.status ?? cell.suggested ?? 'T';
            form.setData({
                vehicle_id: row.vehicle_id,
                date: cell.date,
                status,
                amount: cell.amount ?? defaultAmount(row, status),
                payment_mode: cell.payment_mode ?? paymentModes[0],
                client_id: cell.client_id ?? (isRental(row) ? (row.rental_client_id ?? '') : ''),
                note: '',
            });
            form.clearErrors();
        }
    }, [editing]);
    if (!editing) return null;
    const { row, cell } = editing;
    const noPayment = ['A', 'F'].includes(form.data.status);

    return (
        <Modal
            open
            onClose={onClose}
            title={`${row.plate} · ${dateFr(cell.date, true)}`}
            subtitle={`${row.driver ?? 'Sans chauffeur'} · ${isRental(row) ? `location ${row.rental_client ?? ''} · ${F(dayRate(row))} / jour selon le contrat` : `objectif journalier ${F(row.daily)}`}${cell.holiday ? ` · férié : ${cell.holiday}` : ''}`}
            footer={
                <>
                    {cell.status && (
                        <Button variant="danger-outline" className="mr-auto" onClick={() => router.delete(`/recettes/${week.id}/jours`, { data: { vehicle_id: row.vehicle_id, date: cell.date }, preserveScroll: true, onSuccess: onClose })}>
                            Effacer
                        </Button>
                    )}
                    <Button variant="secondary" onClick={onClose}>
                        Annuler
                    </Button>
                    <Button disabled={form.processing} onClick={() => form.transform((d) => ({ ...d, client_id: d.client_id || null, amount: noPayment ? 0 : d.amount || 0 })).post(`/recettes/${week.id}/jours`, { preserveScroll: true, onSuccess: onClose })}>
                        Enregistrer
                    </Button>
                </>
            }
        >
            {cell.suggested && !cell.status && <Alert tone="blue">Statut suggéré : {statuses[cell.suggested]} (panne, course d'approvisionnement ou jour férié détecté).</Alert>}
            <fieldset>
                <legend className="mb-1.5 text-[13px] font-semibold text-slate-600">Statut du jour</legend>
                <div className="grid grid-cols-5 gap-1.5">
                    {Object.entries(statuses).map(([k, v]) => (
                        <button key={k} type="button" aria-pressed={form.data.status === k} onClick={() => form.setData({ ...form.data, status: k, amount: defaultAmount(row, k) })} className={cx('flex min-h-14 flex-col items-center justify-center rounded-xl border text-xs', form.data.status === k ? 'border-navy bg-navy text-white' : CELL_TONE[k])}>
                            <strong className="text-base">{k}</strong>
                            {v}
                        </button>
                    ))}
                </div>
            </fieldset>
            {!noPayment && (
                <div className="grid grid-cols-2 gap-3">
                    <Field label={isRental(row) ? 'Montant de location du jour' : 'Montant versé'} htmlFor="c-a" error={form.errors.amount}>
                        <MoneyInput id="c-a" value={form.data.amount} onChange={(v) => form.setData('amount', v)} />
                    </Field>
                    <Field label="Mode de versement" htmlFor="c-m">
                        <Select id="c-m" value={form.data.payment_mode} onChange={(e) => form.setData('payment_mode', e.target.value)}>
                            {paymentModes.map((m) => (
                                <option key={m}>{m}</option>
                            ))}
                        </Select>
                    </Field>
                </div>
            )}
            {form.data.status === 'A' && (
                <Field label="Client servi par le camion" htmlFor="c-c" error={form.errors.client_id}>
                    <Select id="c-c" value={form.data.client_id} onChange={(e) => form.setData('client_id', e.target.value)}>
                        <option value="">Choisir…</option>
                        {clients.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name}
                            </option>
                        ))}
                    </Select>
                </Field>
            )}
            <Field label="Note (facultatif)" htmlFor="c-n">
                <Input id="c-n" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
            </Field>
        </Modal>
    );
}
