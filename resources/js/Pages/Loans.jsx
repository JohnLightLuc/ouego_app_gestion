import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { Alert, Button, Drawer, Empty, Field, Input, Modal, MoneyInput, PageHeader, Pill, Progress, Section, Select, Textarea, Tile, Tiles, cx } from '@/Components/ui';
import { F, fmt } from '@/lib/format';

const STATUS = { paid: ['green', 'Payée'], due: ['blue', 'À payer'], late: ['red', 'En retard'] };

function shiftMonth(month, delta) {
    const [y, m] = month.split('-').map(Number);
    const d = new Date(y, m - 1 + delta, 1);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
}

function periodFr(p) {
    const [y, m] = p.split('-').map(Number);
    return new Date(y, m - 1, 1).toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' });
}

export default function Loans({ month, monthLabel, loans, vehicles, modes }) {
    const [paying, setPaying] = useState(null);
    const [creating, setCreating] = useState(false);
    const [detailId, setDetailId] = useState(null);
    const detail = loans.find((l) => l.id === detailId);

    const ofMonth = loans.filter((l) => l.month_status);
    const dueTotal = ofMonth.reduce((a, l) => a + l.monthly, 0);
    const paidTotal = ofMonth.filter((l) => l.month_status === 'paid').reduce((a, l) => a + l.monthly, 0);
    const late = loans.filter((l) => l.overdue.length);
    const remaining = loans.reduce((a, l) => a + l.remaining, 0);
    const go = (m) => router.get('/financement', { mois: m }, { preserveScroll: true, preserveState: true });

    return (
        <AppLayout title="Financement bancaire">
            <PageHeader
                title="Financement bancaire des véhicules"
                subtitle="Mensualités fixes versées à la banque · chaque versement réduit le reste à payer"
                actions={<Button onClick={() => setCreating(true)}>+ Nouveau financement</Button>}
            />

            {late.length > 0 && (
                <Alert tone="red" title={`${late.reduce((a, l) => a + l.overdue.length, 0)} mensualité(s) en retard`}>
                    {late.map((l) => `${l.vehicle} (${l.overdue.map(periodFr).join(', ')})`).join(' · ')}
                </Alert>
            )}

            <Tiles>
                <Tile label={`Échéances de ${monthLabel.toLowerCase()}`} value={F(dueTotal)} sub={`${ofMonth.length} contrat(s)`} />
                <Tile label="Déjà versé ce mois" value={F(paidTotal)} sub={`${ofMonth.filter((l) => l.month_status === 'paid').length} / ${ofMonth.length} mensualité(s)`} valueClass="text-green-700" />
                <Tile label="Reste à verser ce mois" value={F(dueTotal - paidTotal)} valueClass={dueTotal - paidTotal ? 'text-orange-700' : 'text-green-700'} />
                <Tile label="Encours total" value={F(remaining)} sub={`${loans.filter((l) => !l.settled).length} prêt(s) en cours`} highlight />
            </Tiles>

            <Section
                title={`Échéances · ${monthLabel}`}
                actions={
                    <div className="flex items-center gap-1.5">
                        <Button size="sm" variant="secondary" onClick={() => go(shiftMonth(month, -1))} aria-label="Mois précédent">
                            ←
                        </Button>
                        <Input type="month" aria-label="Mois" value={month} onChange={(e) => e.target.value && go(e.target.value)} className="min-h-9 w-40" />
                        <Button size="sm" variant="secondary" onClick={() => go(shiftMonth(month, 1))} aria-label="Mois suivant">
                            →
                        </Button>
                    </div>
                }
                bodyClassName="px-5 py-1"
            >
                {ofMonth.length === 0 && <p className="py-4 text-sm text-slate-600">Aucune échéance ce mois-ci.</p>}
                {ofMonth.map((l) => {
                    const [tone, label] = STATUS[l.month_status];
                    return (
                        <div key={l.id} className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 py-3 text-sm last:border-0">
                            <div className="flex min-w-60 flex-col">
                                <span className="font-bold">
                                    {l.vehicle} · {l.bank}
                                </span>
                                <span className="text-xs text-slate-600">
                                    Contrat {l.contract_no} · échéance le {l.month_due_date}
                                    {l.month_payment && ` · versé le ${l.month_payment.paid_on} (${l.month_payment.mode}, réf. ${l.month_payment.reference})`}
                                </span>
                            </div>
                            <div className="flex items-center gap-3">
                                <strong className="tabular-nums">{F(l.monthly)}</strong>
                                <Pill tone={tone}>{label}</Pill>
                                {l.month_status !== 'paid' && (
                                    <Button size="sm" onClick={() => setPaying({ loan: l, period: month })}>
                                        Enregistrer le versement
                                    </Button>
                                )}
                            </div>
                        </div>
                    );
                })}
            </Section>

            <Section title="Contrats de financement" bodyClassName="overflow-x-auto">
                {loans.length === 0 ? (
                    <Empty title="Aucun financement enregistré" />
                ) : (
                    <table className="t min-w-[1000px]">
                        <thead>
                            <tr>
                                <th scope="col" style={{ width: '16%' }}>Véhicule</th>
                                <th scope="col" style={{ width: '18%' }}>Banque · contrat</th>
                                <th scope="col" className="num" style={{ width: '12%' }}>Mensualité</th>
                                <th scope="col" style={{ width: '22%' }}>Avancement</th>
                                <th scope="col" className="num" style={{ width: '14%' }}>Reste à payer</th>
                                <th scope="col" style={{ width: '10%' }}>État</th>
                                <th scope="col" style={{ width: '8%' }}>
                                    <br />
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {loans.map((l) => (
                                <tr key={l.id}>
                                    <th scope="row" className="font-normal">
                                        <div className="flex flex-col">
                                            <span className="font-bold">{l.vehicle}</span>
                                            <span className="text-xs text-slate-600">{l.vehicle_type}</span>
                                        </div>
                                    </th>
                                    <td>
                                        <div className="flex flex-col">
                                            <span className="font-semibold">{l.bank}</span>
                                            <span className="text-xs text-slate-600">{l.contract_no}</span>
                                        </div>
                                    </td>
                                    <td className="num">{F(l.monthly)}</td>
                                    <td>
                                        <div className="flex flex-col gap-1">
                                            <span className="text-xs text-slate-600">
                                                {l.paid_count} / {l.months} mensualités
                                            </span>
                                            <Progress value={l.paid_count} max={l.months} tone={l.settled ? 'green' : 'navy'} />
                                        </div>
                                    </td>
                                    <td className="num font-extrabold">{F(l.remaining)}</td>
                                    <td>{l.settled ? <Pill tone="green">Soldé</Pill> : l.overdue.length ? <Pill tone="red">{l.overdue.length} en retard</Pill> : <Pill tone="blue">À jour</Pill>}</td>
                                    <td className="text-right">
                                        <Button size="sm" variant="soft" onClick={() => setDetailId(l.id)}>
                                            Détail
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr>
                                <th scope="row">Total</th>
                                <td>
                                    <br />
                                </td>
                                <td className="num">{F(loans.filter((l) => !l.settled).reduce((a, l) => a + l.monthly, 0))}</td>
                                <td>
                                    <br />
                                </td>
                                <td className="num">{F(remaining)}</td>
                                <td colSpan={2}>
                                    <br />
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                )}
            </Section>

            <PayModal paying={paying} onClose={() => setPaying(null)} modes={modes} />
            <CreateModal open={creating} onClose={() => setCreating(false)} vehicles={vehicles} month={month} />
            <LoanDrawer loan={detail} onClose={() => setDetailId(null)} onPay={(period) => setPaying({ loan: detail, period })} />
        </AppLayout>
    );
}

function PayModal({ paying, onClose, modes }) {
    const { today } = usePage().props;
    const form = useForm({ period: '', paid_on: today, mode: modes[0], reference: '', receipt: null });
    const [seeded, setSeeded] = useState(null);
    if (paying && seeded !== paying) {
        setSeeded(paying);
        form.setData({ period: paying.period, paid_on: today, mode: modes[0], reference: '', receipt: null });
        form.clearErrors();
    }
    if (!paying) return null;
    const { loan } = paying;
    return (
        <Modal
            open
            onClose={onClose}
            title={`Versement à la banque · ${loan.vehicle}`}
            subtitle={`${loan.bank} · contrat ${loan.contract_no} · mensualité fixe ${F(loan.monthly)}`}
            footer={
                <>
                    <Button variant="secondary" onClick={onClose}>
                        Annuler
                    </Button>
                    <Button disabled={form.processing || !form.data.reference.trim()} onClick={() => form.post(`/financement/${loan.id}/versements`, { forceFormData: true, preserveScroll: true, onSuccess: onClose })}>
                        Enregistrer {F(loan.monthly)}
                    </Button>
                </>
            }
        >
            <div className="grid grid-cols-2 gap-3">
                <Field label="Mensualité de" htmlFor="lp-p" error={form.errors.period}>
                    <Input id="lp-p" type="month" value={form.data.period} onChange={(e) => form.setData('period', e.target.value)} />
                </Field>
                <Field label="Date du versement" htmlFor="lp-d" error={form.errors.paid_on}>
                    <Input id="lp-d" type="date" value={form.data.paid_on} onChange={(e) => form.setData('paid_on', e.target.value)} />
                </Field>
                <Field label="Mode" htmlFor="lp-m">
                    <Select id="lp-m" value={form.data.mode} onChange={(e) => form.setData('mode', e.target.value)}>
                        {modes.map((m) => (
                            <option key={m}>{m}</option>
                        ))}
                    </Select>
                </Field>
                <Field label="Référence bancaire" htmlFor="lp-r" error={form.errors.reference}>
                    <Input id="lp-r" value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} placeholder="N° d'opération" />
                </Field>
            </div>
            <Field label="Avis de débit / reçu (facultatif)" htmlFor="lp-f" error={form.errors.receipt}>
                <input id="lp-f" type="file" accept=".jpg,.jpeg,.png,.pdf" onChange={(e) => form.setData('receipt', e.target.files[0])} className="text-sm" />
            </Field>
            <div className="flex justify-between rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-3 text-sm">
                <span>Reste à payer après ce versement</span>
                <strong>{F(Math.max(0, loan.remaining - loan.monthly))}</strong>
            </div>
        </Modal>
    );
}

function CreateModal({ open, onClose, vehicles, month }) {
    const form = useForm({ vehicle_id: '', bank: '', contract_no: '', financed_amount: '', monthly_amount: '', months: 36, first_period: month, due_day: 5, notes: '' });
    if (!open) return null;
    const total = (Number(form.data.monthly_amount) || 0) * (Number(form.data.months) || 0);
    const cost = total - (Number(form.data.financed_amount) || 0);
    return (
        <Modal
            open
            onClose={onClose}
            wide
            title="Nouveau financement"
            subtitle="Prêt bancaire remboursé par mensualités fixes"
            footer={
                <>
                    <Button variant="secondary" onClick={onClose}>
                        Annuler
                    </Button>
                    <Button
                        disabled={form.processing}
                        onClick={() =>
                            form.post('/financement', {
                                preserveScroll: true,
                                onSuccess: () => {
                                    form.reset();
                                    onClose();
                                },
                            })
                        }
                    >
                        Créer le financement
                    </Button>
                </>
            }
        >
            <div className="grid grid-cols-2 gap-3">
                <Field label="Véhicule" htmlFor="ln-v" error={form.errors.vehicle_id}>
                    <Select id="ln-v" value={form.data.vehicle_id} onChange={(e) => form.setData('vehicle_id', e.target.value)}>
                        <option value="">Choisir…</option>
                        {vehicles.map((v) => (
                            <option key={v.id} value={v.id}>
                                {v.plate} · {v.type}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Banque" htmlFor="ln-b" error={form.errors.bank}>
                    <Input id="ln-b" value={form.data.bank} onChange={(e) => form.setData('bank', e.target.value)} />
                </Field>
                <Field label="N° de contrat" htmlFor="ln-c" error={form.errors.contract_no}>
                    <Input id="ln-c" value={form.data.contract_no} onChange={(e) => form.setData('contract_no', e.target.value)} />
                </Field>
                <Field label="Montant financé" htmlFor="ln-f" error={form.errors.financed_amount}>
                    <MoneyInput id="ln-f" value={form.data.financed_amount} onChange={(v) => form.setData('financed_amount', v)} />
                </Field>
                <Field label="Mensualité fixe" htmlFor="ln-m" error={form.errors.monthly_amount}>
                    <MoneyInput id="ln-m" value={form.data.monthly_amount} onChange={(v) => form.setData('monthly_amount', v)} />
                </Field>
                <Field label="Nombre de mensualités" htmlFor="ln-n" error={form.errors.months}>
                    <Input id="ln-n" type="number" min={1} max={240} value={form.data.months} onChange={(e) => form.setData('months', e.target.value)} />
                </Field>
                <Field label="Première échéance" htmlFor="ln-p" error={form.errors.first_period}>
                    <Input id="ln-p" type="month" value={form.data.first_period} onChange={(e) => form.setData('first_period', e.target.value)} />
                </Field>
                <Field label="Jour d'échéance (1 à 28)" htmlFor="ln-d" error={form.errors.due_day}>
                    <Input id="ln-d" type="number" min={1} max={28} value={form.data.due_day} onChange={(e) => form.setData('due_day', e.target.value)} />
                </Field>
            </div>
            <Field label="Notes" htmlFor="ln-no">
                <Textarea id="ln-no" rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
            </Field>
            <div className="flex flex-col gap-1 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-3 text-[13px]">
                <div className="flex justify-between">
                    <span>Total des mensualités</span>
                    <strong>{F(total)}</strong>
                </div>
                <div className="flex justify-between">
                    <span>Coût du crédit (total − financé)</span>
                    <strong className={cost < 0 ? 'text-red-700' : undefined}>{F(cost)}</strong>
                </div>
            </div>
        </Modal>
    );
}

function LoanDrawer({ loan, onClose, onPay }) {
    if (!loan) return null;
    return (
        <Drawer open onClose={onClose} title={`${loan.vehicle} · ${loan.bank}`} subtitle={`Contrat ${loan.contract_no} · ${periodFr(loan.first_period)} → ${periodFr(loan.last_period)} · le ${loan.due_day} du mois`}>
            <div className="grid grid-cols-2 gap-2 text-sm">
                {[
                    ['Montant financé', F(loan.financed)],
                    ['Total dû', F(loan.total_due)],
                    ['Déjà remboursé', F(loan.repaid)],
                    ['Reste à payer', F(loan.remaining)],
                ].map(([k, v]) => (
                    <div key={k} className="rounded-xl bg-slate-50 p-3">
                        <div className="text-xs text-slate-600">{k}</div>
                        <strong>{v}</strong>
                    </div>
                ))}
            </div>
            <Progress value={loan.paid_count} max={loan.months} tone={loan.settled ? 'green' : 'navy'} />
            <p className="text-sm text-slate-600">
                {loan.paid_count} mensualité(s) payée(s) sur {loan.months} · {fmt(loan.months - loan.paid_count)} restante(s)
            </p>

            {loan.overdue.length > 0 && (
                <Alert tone="red" title="Mensualités en retard">
                    <div className="mt-1 flex flex-wrap gap-2">
                        {loan.overdue.map((p) => (
                            <Button key={p} size="sm" variant="danger-outline" onClick={() => onPay(p)}>
                                Régler {periodFr(p)}
                            </Button>
                        ))}
                    </div>
                </Alert>
            )}

            {loan.next.length > 0 && (
                <div>
                    <h3 className="mb-2 text-sm font-bold">Prochaines échéances</h3>
                    {loan.next.map((n) => (
                        <div key={n.period} className="flex items-center justify-between border-b border-slate-100 py-2 text-sm last:border-0">
                            <span>
                                {periodFr(n.period)} · le {n.date}
                            </span>
                            <Button size="sm" variant="soft" onClick={() => onPay(n.period)}>
                                Payer
                            </Button>
                        </div>
                    ))}
                </div>
            )}

            <div>
                <h3 className="mb-2 text-sm font-bold">Derniers versements</h3>
                {loan.history.length === 0 && <p className="text-sm text-slate-600">Aucun versement enregistré.</p>}
                {loan.history.map((h) => (
                    <div key={h.period} className={cx('flex justify-between gap-2 border-b border-slate-100 py-2 text-sm last:border-0')}>
                        <span>
                            <strong>{periodFr(h.period)}</strong>
                            <span className="block text-xs text-slate-600">
                                {h.paid_on} · {h.mode} · réf. {h.reference}
                                {h.receipt && (
                                    <>
                                        {' · '}
                                        <a className="font-semibold text-navy underline" href={h.receipt} target="_blank" rel="noreferrer">
                                            reçu
                                        </a>
                                    </>
                                )}
                            </span>
                        </span>
                        <strong>{F(h.amount)}</strong>
                    </div>
                ))}
            </div>
        </Drawer>
    );
}
