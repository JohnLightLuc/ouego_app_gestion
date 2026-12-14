import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { Alert, Button, Empty, Field, Input, MoneyInput, PageHeader, Pill, Progress, Section, Select, Tile, Tiles } from '@/Components/ui';
import { F, signedF } from '@/lib/format';

const TONE = { pending: 'orange', validated: 'green', adjusted: 'orange', rejected: 'red' };

export default function Validation({ week, summary, disbursements, modes, pendingWeeks, history }) {
    if (!week) {
        return (
            <AppLayout title="Validation & décaissement">
                <Empty title="Aucune semaine à valider" />
                <History history={history} />
            </AppLayout>
        );
    }
    const pending = summary.lines.filter((l) => l.decision === 'pending').length;
    const anyRejected = summary.lines.some((l) => l.decision === 'rejected');

    return (
        <AppLayout title="Validation & décaissement">
            <PageHeader
                title={`Validation & décaissement · ${week.code}`}
                subtitle={week.submitted_at ? `Soumis le ${week.submitted_at} par ${week.submitter}` : week.status_label}
                actions={<Pill tone={week.can_decide ? 'orange' : 'green'}>{week.status_label}</Pill>}
            />

            {pendingWeeks.length > 0 && !pendingWeeks.some((w) => w.id === week.id) && (
                <Alert tone="orange" title="Budget soumis en attente" action={<Button size="sm" onClick={() => router.get('/validation', { week: pendingWeeks[0].id })}>Ouvrir {pendingWeeks[0].code}</Button>} />
            )}
            {week.self_submitted && week.can_decide && <Alert tone="red">Vous avez soumis ce budget : une même personne ne peut pas le valider.</Alert>}

            <Tiles>
                <Tile label="Budget demandé" value={F(summary.planned_total)} sub={`${summary.lines.length} rubriques`} />
                <Tile label="Validé à ce stade" value={F(summary.validated_total)} sub={pending ? `${pending} décision(s) en attente` : 'Toutes les rubriques décidées'} />
                <Tile label="Reliquat reporté" value={signedF(summary.carryover_total)} sub="Semaine précédente" valueClass={summary.carryover_total < 0 ? 'text-red-700' : 'text-green-700'} />
                <Tile label="Complément" value={F(summary.complement)} sub="Validé − reliquat (RG-11)" highlight />
            </Tiles>

            <Section title="Décision par rubrique" bodyClassName="overflow-x-auto">
                <table className="t min-w-[1000px]">
                    <thead>
                        <tr>
                            <th scope="col" style={{ width: '24%' }}>Rubrique</th>
                            <th scope="col" className="num" style={{ width: '13%' }}>Montant demandé</th>
                            <th scope="col" className="num" style={{ width: '13%' }}>Reliquat reporté</th>
                            <th scope="col" className="num" style={{ width: '13%' }}>Montant validé</th>
                            <th scope="col" style={{ width: '37%' }}>Décision</th>
                        </tr>
                    </thead>
                    <tbody>
                        {summary.lines.map((l) => (
                            <DecisionRow key={l.id} line={l} canDecide={week.can_decide && !week.self_submitted} />
                        ))}
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row">Total</th>
                            <td className="num">{F(summary.planned_total)}</td>
                            <td className="num">{signedF(summary.carryover_total)}</td>
                            <td className="num">{F(summary.validated_total)}</td>
                            <td className="text-[13px] font-semibold text-slate-600">
                                Complément = {F(summary.validated_total)} − {signedF(summary.carryover_total)} = <strong className="text-slate-900">{F(summary.complement)}</strong>
                            </td>
                        </tr>
                    </tfoot>
                </table>
                {week.can_decide && (
                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-5 py-3.5">
                        <span className="text-[13px] text-slate-600">{pending ? 'Décidez chaque rubrique avant d’envoyer.' : 'Toutes les rubriques sont décidées.'}</span>
                        <div className="flex gap-2">
                            {pending > 0 && !week.self_submitted && (
                                <Button variant="success" onClick={() => validateAll(summary.lines.filter((l) => l.decision === 'pending'))}>
                                    Valider les rubriques restantes
                                </Button>
                            )}
                            <Button disabled={pending > 0} onClick={() => router.post(`/validation/${week.id}/envoyer`, {}, { preserveScroll: true })}>
                                {anyRejected ? 'Renvoyer le budget avec les rejets' : `Valider le budget ${week.code}`}
                            </Button>
                        </div>
                    </div>
                )}
            </Section>

            {week.can_disburse && <Disburse week={week} summary={summary} disbursements={disbursements} modes={modes} />}
            <History history={history} />
        </AppLayout>
    );
}

// Les visites Inertia concurrentes s'annulent : on valide les rubriques l'une après l'autre.
function validateAll(lines) {
    const [first, ...rest] = lines;
    if (!first) return;
    router.post(`/rubriques/${first.id}/decision`, { decision: 'validated' }, { preserveScroll: true, onSuccess: () => validateAll(rest) });
}

function DecisionRow({ line, canDecide }) {
    const [mode, setMode] = useState(null);
    const form = useForm({ decision: '', amount: line.planned, reason: '' });
    const send = (decision) =>
        form.transform((d) => ({ ...d, decision })).post(`/rubriques/${line.id}/decision`, {
            preserveScroll: true,
            onSuccess: () => setMode(null),
        });

    return (
        <tr className={line.decision === 'pending' ? 'bg-orange-50/50' : undefined}>
            <th scope="row" className="font-normal">
                <div className="flex flex-col">
                    <span className="font-bold">{line.label}</span>
                    <span className="text-xs text-slate-600">
                        {line.computed ? 'Total de l’annexe' : line.category === 'custom' ? 'Rubrique ajoutée' : 'Montant saisi'}
                        {line.requires_detail && ' · bilan détaillé requis'}
                    </span>
                </div>
            </th>
            <td className="num">{F(line.planned)}</td>
            <td className={`num font-semibold ${line.carryover < 0 ? 'text-red-700' : line.carryover > 0 ? 'text-green-700' : 'text-slate-500'}`}>{signedF(line.carryover)}</td>
            <td className="num font-extrabold">{line.validated === null ? '—' : F(line.validated)}</td>
            <td>
                {mode ? (
                    <div className="flex flex-wrap items-end gap-2">
                        {mode === 'adjusted' && (
                            <Field label="Montant validé" htmlFor={`amt-${line.id}`} className="w-36">
                                <MoneyInput id={`amt-${line.id}`} value={form.data.amount} onChange={(v) => form.setData('amount', v)} className="min-h-9" />
                            </Field>
                        )}
                        <Field label="Motif (obligatoire)" htmlFor={`r-${line.id}`} className="min-w-40 flex-1">
                            <Input id={`r-${line.id}`} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} className="min-h-9" />
                        </Field>
                        <Button size="sm" onClick={() => send(mode)} disabled={!form.data.reason.trim()}>
                            Confirmer
                        </Button>
                        <Button size="sm" variant="secondary" onClick={() => setMode(null)}>
                            Annuler
                        </Button>
                    </div>
                ) : canDecide && line.decision === 'pending' ? (
                    <div className="flex flex-wrap gap-1.5">
                        <Button size="sm" variant="success" onClick={() => send('validated')}>
                            Valider
                        </Button>
                        <Button size="sm" variant="secondary" onClick={() => setMode('adjusted')}>
                            Ajuster le montant
                        </Button>
                        <Button size="sm" variant="danger-outline" onClick={() => setMode('rejected')}>
                            Rejeter
                        </Button>
                    </div>
                ) : (
                    <div className="flex flex-wrap items-center gap-2">
                        <Pill tone={TONE[line.decision]}>{line.decision_label}</Pill>
                        {line.reason && <span className="text-xs text-slate-600">{line.reason}</span>}
                        {canDecide && line.decision !== 'pending' && (
                            <button type="button" className="text-xs font-semibold text-navy underline" onClick={() => setMode(line.decision === 'validated' ? 'adjusted' : line.decision)}>
                                Modifier
                            </button>
                        )}
                    </div>
                )}
            </td>
        </tr>
    );
}

function Disburse({ week, summary, disbursements, modes }) {
    const { today } = usePage().props;
    const form = useForm({ amount: summary.remaining_to_disburse, paid_on: today, mode: modes[1], reference: '' });
    const submit = (e) => {
        e.preventDefault();
        form.post(`/validation/${week.id}/decaissements`, { preserveScroll: true, onSuccess: () => form.reset('reference') });
    };
    return (
        <Section title={`Décaissement du complément · ${week.code}`} actions={<span className="text-sm">Reste à décaisser : <strong className="text-orange-700">{F(summary.remaining_to_disburse)}</strong></span>} bodyClassName="flex flex-col gap-4 p-5">
            <Progress value={summary.disbursed} max={summary.complement || 1} tone="orange" />
            {summary.remaining_to_disburse > 0 && (
                <form onSubmit={submit} className="grid items-end gap-2.5" style={{ gridTemplateColumns: '1fr 1fr 1fr 1.4fr auto' }}>
                    <Field label="Montant" htmlFor="d-a" error={form.errors.amount}>
                        <MoneyInput id="d-a" value={form.data.amount} onChange={(v) => form.setData('amount', v)} />
                    </Field>
                    <Field label="Date" htmlFor="d-d" error={form.errors.paid_on}>
                        <Input id="d-d" type="date" value={form.data.paid_on} onChange={(e) => form.setData('paid_on', e.target.value)} />
                    </Field>
                    <Field label="Mode" htmlFor="d-m">
                        <Select id="d-m" value={form.data.mode} onChange={(e) => form.setData('mode', e.target.value)}>
                            {modes.map((m) => (
                                <option key={m}>{m}</option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Référence" htmlFor="d-r">
                        <Input id="d-r" value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} placeholder="N° de reçu ou de transaction" />
                    </Field>
                    <Button type="submit" disabled={form.processing}>
                        Décaisser
                    </Button>
                </form>
            )}
            {disbursements.map((d) => (
                <div key={d.id} className="flex flex-wrap items-center justify-between gap-2.5 rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    <span>
                        <strong>{F(d.amount)}</strong> · {d.mode} · {d.reference ? `réf. ${d.reference} · ` : ''}
                        {d.paid_on}
                    </span>
                    <Pill tone={d.confirmed ? 'green' : 'orange'}>{d.confirmed ? 'Réception confirmée' : 'En attente de confirmation de l’Office Manager'}</Pill>
                </div>
            ))}
        </Section>
    );
}

function History({ history }) {
    return (
        <Section title="Historique des décaissements" bodyClassName="overflow-x-auto">
            <table className="t">
                <thead>
                    <tr>
                        <th scope="col" style={{ width: '20%' }}>Semaine</th>
                        <th scope="col" className="num" style={{ width: '25%' }}>Complément</th>
                        <th scope="col" className="num" style={{ width: '25%' }}>Décaissé</th>
                        <th scope="col" style={{ width: '30%' }}>Statut</th>
                    </tr>
                </thead>
                <tbody>
                    {history.map((h) => (
                        <tr key={h.id}>
                            <th scope="row">
                                <button type="button" className="font-bold text-navy" onClick={() => router.get('/validation', { week: h.id })}>
                                    {h.code}
                                </button>
                            </th>
                            <td className="num">{F(h.complement)}</td>
                            <td className="num font-bold">{F(h.disbursed)}</td>
                            <td>
                                <Pill tone={h.disbursed >= h.complement ? 'green' : 'orange'}>{h.status}</Pill>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </Section>
    );
}
