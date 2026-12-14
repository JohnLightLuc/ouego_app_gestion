import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { Button, Empty, Field, Input, MoneyInput, PageHeader, Pill, Progress, Section, Segmented, Select, Tile, Tiles, cx } from '@/Components/ui';
import { F, signedF } from '@/lib/format';
import { NewWeekButton } from './Budget';

const PRIO_TONE = { haute: 'red', normale: 'blue', basse: 'gray' };

export default function Office({ week, line, needs, expenses, categories, priorities, hasPrevious }) {
    const { today } = usePage().props;
    const [tab, setTab] = useState(week?.editable ? 'needs' : 'spend');
    if (!week) {
        return (
            <AppLayout title="Annexe du bureau">
                <Empty title="Aucune semaine" action={<NewWeekButton />} />
            </AppLayout>
        );
    }
    const planned = needs.filter((n) => n.status === 'planned').reduce((a, n) => a + n.amount, 0);
    const spent = expenses.reduce((a, e) => a + e.amount, 0);
    const missing = expenses.filter((e) => !e.receipt && !e.waived).length;

    return (
        <AppLayout title="Annexe du bureau">
            <PageHeader
                title={`Annexe du bureau · ${week.code}`}
                subtitle="Besoins de la semaine à budgéter, puis suivi des dépenses réelles"
                actions={
                    <Segmented
                        label="Vue"
                        value={tab}
                        onChange={setTab}
                        options={[
                            { value: 'needs', label: 'Besoins' },
                            { value: 'spend', label: 'Dépenses réelles' },
                        ]}
                    />
                }
            />

            {tab === 'needs' ? (
                <>
                    <Tiles min={200}>
                        <Tile label="Nombre de besoins" value={needs.length} sub={`${needs.filter((n) => n.priority === 'haute').length} en priorité haute`} />
                        <Tile label="Montant validé" value={line?.validated === null || line?.validated === undefined ? '—' : F(line.validated)} sub={line?.reason ?? 'Après validation du DG'} />
                        <Tile label="Total de l'annexe" value={F(planned)} sub="Alimente la rubrique Bureau" highlight />
                    </Tiles>
                    <Section
                        title="Besoins de la semaine"
                        actions={week.editable && hasPrevious && <Button variant="secondary" onClick={() => router.post(`/annexe-bureau/${week.id}/dupliquer`, {}, { preserveScroll: true })}>Reprendre les besoins récurrents</Button>}
                        bodyClassName="overflow-x-auto"
                    >
                        <table className="t min-w-[900px]">
                            <thead>
                                <tr>
                                    <th scope="col" style={{ width: '28%' }}>Libellé</th>
                                    <th scope="col" style={{ width: '14%' }}>Catégorie</th>
                                    <th scope="col" className="num" style={{ width: '10%' }}>Quantité</th>
                                    <th scope="col" className="num" style={{ width: '14%' }}>Prix unitaire</th>
                                    <th scope="col" className="num" style={{ width: '12%' }}>Montant</th>
                                    <th scope="col" style={{ width: '10%' }}>Priorité</th>
                                    <th scope="col" style={{ width: '12%' }}>
                                        <br />
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {needs.map((n) => (
                                    <NeedRow key={n.id} need={n} editable={week.editable} priorities={priorities} />
                                ))}
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th scope="row">Total</th>
                                    <td colSpan={3}>
                                        <br />
                                    </td>
                                    <td className="num">{F(planned)}</td>
                                    <td colSpan={2}>
                                        <br />
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </Section>
                    {week.editable && <AddNeed week={week} categories={categories} priorities={priorities} />}
                </>
            ) : (
                <>
                    <Tiles min={200}>
                        <Tile label="Budget Bureau validé" value={F(line?.validated ?? 0)} sub={line?.decision === 'adjusted' ? 'Validé avec ajustement' : 'Montant validé'} />
                        <Tile label="Dépensé" value={F(spent)} sub={line?.validated ? `${Math.round((spent / line.validated) * 100)} % du validé` : ''} />
                        <Tile label="Reste" value={signedF((line?.validated ?? 0) - spent)} valueClass={(line?.validated ?? 0) - spent < 0 ? 'text-red-700' : 'text-green-700'} sub="Reliquat projeté" />
                        <Tile label="Justificatifs manquants" value={missing} valueClass={missing ? 'text-red-700' : 'text-green-700'} sub={missing ? 'À joindre avant la clôture' : 'Tout est en ordre'} />
                    </Tiles>
                    <div className="flex flex-wrap items-start gap-5">
                        <Section title="Prévu vs réalisé, par besoin" className="min-w-0 flex-[999_1_520px]" bodyClassName="flex flex-col gap-3.5 p-5">
                            {needs.map((n) => {
                                const over = n.spent > n.amount;
                                return (
                                    <div key={n.id} className="flex flex-col gap-1.5">
                                        <div className="flex justify-between gap-2 text-[13px]">
                                            <span className={cx('font-semibold', n.status === 'deferred' && 'text-slate-500 line-through')}>{n.label}</span>
                                            <span className="text-slate-600">
                                                <strong className={over ? 'text-red-700' : 'text-slate-900'}>{F(n.spent)}</strong> / {F(n.status === 'planned' ? n.amount : 0)}
                                            </span>
                                        </div>
                                        <Progress value={n.spent} max={n.amount || 1} tone={over ? 'red' : 'navy'} />
                                    </div>
                                );
                            })}
                        </Section>
                        {week.spendable && line?.validated !== null && <AddExpense week={week} line={line} needs={needs} today={today} />}
                    </div>
                    <Section title="Dépenses enregistrées" bodyClassName="px-5 py-1">
                        {expenses.length === 0 && <p className="py-4 text-sm text-slate-600">Aucune dépense.</p>}
                        {expenses.map((e) => (
                            <div key={e.id} className="grid items-center gap-3 border-b border-slate-100 py-3 text-sm last:border-0" style={{ gridTemplateColumns: '70px 1.6fr 1.3fr 120px 190px' }}>
                                <span className="text-slate-600">{e.date}</span>
                                <span className="font-semibold">{e.label}</span>
                                <span className={cx('text-[13px]', e.need ? 'text-slate-600' : 'text-orange-700')}>{e.need ?? 'Dépense non prévue'}</span>
                                <span className="text-right font-extrabold tabular-nums">{F(e.amount)}</span>
                                <div className="text-right">{e.receipt ? <a href={e.receipt} target="_blank" rel="noreferrer"><Pill tone="green">Justificatif joint</Pill></a> : <ReceiptUpload expenseId={e.id} />}</div>
                            </div>
                        ))}
                    </Section>
                </>
            )}
        </AppLayout>
    );
}

export function ReceiptUpload({ expenseId }) {
    return (
        <label className="inline-flex min-h-9 cursor-pointer items-center rounded-lg bg-red-100 px-3 text-xs font-bold text-red-700">
            Joindre le justificatif
            <input
                type="file"
                accept=".jpg,.jpeg,.png,.pdf"
                className="sr-only"
                onChange={(e) => e.target.files[0] && router.post(`/depenses/${expenseId}/justificatif`, { receipt: e.target.files[0] }, { forceFormData: true, preserveScroll: true })}
            />
        </label>
    );
}

function NeedRow({ need, editable, priorities }) {
    const [qty, setQty] = useState(need.quantity);
    const [price, setPrice] = useState(need.unit_price);
    const patch = (data) => router.patch(`/besoins/${need.id}`, data, { preserveScroll: true });
    const deferred = need.status === 'deferred';
    return (
        <tr className={deferred ? 'opacity-60' : undefined}>
            <th scope="row" className={cx('font-semibold', deferred && 'line-through')}>
                {need.label}
            </th>
            <td className="text-slate-600">{need.category}</td>
            <td className="num">{editable ? <Input aria-label={`Quantité ${need.label}`} type="number" min={1} value={qty} onChange={(e) => setQty(e.target.value)} onBlur={() => Number(qty) !== need.quantity && patch({ quantity: Number(qty) })} className="ml-auto min-h-9 w-20 text-right" /> : need.quantity}</td>
            <td className="num">{editable ? <MoneyInput aria-label={`Prix unitaire ${need.label}`} value={price} onChange={setPrice} onBlur={() => price !== need.unit_price && patch({ unit_price: price || 0 })} className="ml-auto min-h-9 w-32" /> : F(need.unit_price)}</td>
            <td className="num font-extrabold">{F(need.amount)}</td>
            <td>
                {editable ? (
                    <Select aria-label={`Priorité ${need.label}`} value={need.priority} onChange={(e) => patch({ priority: e.target.value })} className="min-h-9">
                        {Object.entries(priorities).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </Select>
                ) : (
                    <Pill tone={PRIO_TONE[need.priority]}>{priorities[need.priority]}</Pill>
                )}
            </td>
            <td className="text-right">
                {editable && (
                    <div className="flex justify-end gap-3 text-xs font-bold">
                        <button type="button" className="text-navy" onClick={() => patch({ status: deferred ? 'planned' : 'deferred' })}>
                            {deferred ? 'Rétablir' : 'Reporter'}
                        </button>
                        <button type="button" className="text-red-700" onClick={() => router.delete(`/besoins/${need.id}`, { preserveScroll: true })}>
                            Supprimer
                        </button>
                    </div>
                )}
                {!editable && deferred && <Pill tone="gray">Reporté</Pill>}
            </td>
        </tr>
    );
}

function AddNeed({ week, categories, priorities }) {
    const form = useForm({ label: '', category: categories[0], quantity: 1, unit_price: '', priority: 'normale' });
    const submit = (e) => {
        e.preventDefault();
        form.post(`/annexe-bureau/${week.id}/besoins`, { preserveScroll: true, onSuccess: () => form.reset() });
    };
    return (
        <Section title="Ajouter un besoin">
            <form onSubmit={submit} className="grid items-end gap-2.5" style={{ gridTemplateColumns: '2fr 1.2fr 0.7fr 1fr 1fr auto' }}>
                <Field label="Libellé" htmlFor="n-l" error={form.errors.label}>
                    <Input id="n-l" value={form.data.label} onChange={(e) => form.setData('label', e.target.value)} placeholder="Ex. : rames de papier" />
                </Field>
                <Field label="Catégorie" htmlFor="n-c">
                    <Select id="n-c" value={form.data.category} onChange={(e) => form.setData('category', e.target.value)}>
                        {categories.map((c) => (
                            <option key={c}>{c}</option>
                        ))}
                    </Select>
                </Field>
                <Field label="Qté" htmlFor="n-q" error={form.errors.quantity}>
                    <Input id="n-q" type="number" min={1} value={form.data.quantity} onChange={(e) => form.setData('quantity', e.target.value)} />
                </Field>
                <Field label="Prix unitaire" htmlFor="n-p" error={form.errors.unit_price}>
                    <MoneyInput id="n-p" value={form.data.unit_price} onChange={(v) => form.setData('unit_price', v)} />
                </Field>
                <Field label="Priorité" htmlFor="n-pr">
                    <Select id="n-pr" value={form.data.priority} onChange={(e) => form.setData('priority', e.target.value)}>
                        {Object.entries(priorities).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Button type="submit" disabled={form.processing}>
                    Ajouter
                </Button>
            </form>
        </Section>
    );
}

function AddExpense({ week, line, needs, today }) {
    const form = useForm({ budget_line_id: line.id, office_need_id: '', date: today, label: '', amount: '', receipt: null });
    const submit = (e) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, office_need_id: d.office_need_id || null, label: d.label || needs.find((n) => String(n.id) === String(d.office_need_id))?.label || '' })).post(`/journee/${week.id}/depenses`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.reset('label', 'amount', 'receipt', 'office_need_id'),
        });
    };
    return (
        <Section title="Saisir une dépense" className="min-w-0 flex-[1_1_320px]">
            <form onSubmit={submit} className="flex flex-col gap-3">
                <Field label="Besoin rattaché" htmlFor="e-n">
                    <Select id="e-n" value={form.data.office_need_id} onChange={(e) => form.setData('office_need_id', e.target.value)}>
                        <option value="">Dépense non prévue</option>
                        {needs.filter((n) => n.status === 'planned').map((n) => (
                            <option key={n.id} value={n.id}>
                                {n.label}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Libellé" htmlFor="e-l" error={form.errors.label}>
                    <Input id="e-l" value={form.data.label} onChange={(e) => form.setData('label', e.target.value)} placeholder="Reprend le besoin si vide" />
                </Field>
                <div className="grid grid-cols-2 gap-3">
                    <Field label="Date" htmlFor="e-d" error={form.errors.date}>
                        <Input id="e-d" type="date" value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} />
                    </Field>
                    <Field label="Montant" htmlFor="e-a" error={form.errors.amount}>
                        <MoneyInput id="e-a" value={form.data.amount} onChange={(v) => form.setData('amount', v)} />
                    </Field>
                </div>
                <Field label="Justificatif (photo ou PDF)" htmlFor="e-r" error={form.errors.receipt}>
                    <input id="e-r" type="file" accept=".jpg,.jpeg,.png,.pdf" onChange={(e) => form.setData('receipt', e.target.files[0])} className="text-sm" />
                </Field>
                <Button type="submit" disabled={form.processing}>
                    Enregistrer la dépense
                </Button>
                <span className="text-xs text-slate-600">La dépense est imputée à la rubrique Bureau.</span>
            </form>
        </Section>
    );
}
