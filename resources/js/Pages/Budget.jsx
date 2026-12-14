import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { Button, Empty, Field, Input, Modal, MoneyInput, PageHeader, Pill, Progress, Section, Tile, Tiles, cx } from '@/Components/ui';
import { F, fmt, signedF } from '@/lib/format';

const FLOW = ['brouillon', 'soumise', 'validee', 'decaissee', 'en_cours', 'en_cloture', 'cloturee'];
const DECISION_TONE = { pending: 'orange', validated: 'green', adjusted: 'orange', rejected: 'red' };
const CAT_LABEL = { sable: 'Sable', gravier: 'Gravier', ciment_fer: 'Ciment et fer' };

export function NewWeekButton({ label = 'Créer la semaine suivante' }) {
    const { auth } = usePage().props;
    if (auth.user.role !== 'om') return null;
    return (
        <Button variant="secondary" onClick={() => router.post('/semaines')}>
            {label}
        </Button>
    );
}

export default function Budget({ week, statuses, summary, supply, officeNeeds, disbursements }) {
    const { auth } = usePage().props;
    const isOm = auth.user.role === 'om';
    const [propose, setPropose] = useState(false);

    if (!week) {
        return (
            <AppLayout title="Budget prévisionnel">
                <Empty title="Aucune semaine budgétaire" action={<NewWeekButton label="Créer la première semaine" />}>
                    La semaine reprend automatiquement les reliquats de la semaine précédente clôturée.
                </Empty>
            </AppLayout>
        );
    }

    const stepIndex = FLOW.indexOf(week.status === 'rejetee' ? 'brouillon' : week.status);

    return (
        <AppLayout title={`Budget ${week.code}`}>
            <PageHeader
                title={`Budget prévisionnel global · ${week.code}`}
                subtitle={[
                    week.submitter && `Soumis par ${week.submitter} le ${week.submitted_at}`,
                    week.decider && `Décision de ${week.decider} le ${week.decided_at}`,
                ].filter(Boolean).join(' · ') || 'En préparation'}
                actions={
                    <>
                        <NewWeekButton />
                        <Button variant="secondary" onClick={() => window.print()}>
                            Imprimer / PDF
                        </Button>
                        {isOm && week.status !== 'cloturee' && week.status !== 'en_cloture' && (
                            <Button variant="secondary" onClick={() => setPropose(true)}>
                                + {week.editable ? 'Ajouter une rubrique' : 'Proposer une rubrique'}
                            </Button>
                        )}
                        {isOm && week.editable && (
                            <Button onClick={() => router.post(`/budget/${week.id}/soumettre`, {}, { preserveScroll: true })}>Soumettre au Directeur Général</Button>
                        )}
                        {!isOm && (week.status === 'soumise' || summary.pending_lines > 0 || summary.remaining_to_disburse > 0) && (
                            <Link href={`/validation?week=${week.id}`} className="inline-flex min-h-11 items-center rounded-[10px] bg-navy px-4 text-sm font-bold text-white">
                                Valider / décaisser
                            </Link>
                        )}
                    </>
                }
            />

            {week.status === 'rejetee' && (
                <div role="alert" className="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900">
                    <strong>Budget renvoyé par le Directeur Général.</strong> Corrigez les rubriques rejetées puis soumettez à nouveau.
                </div>
            )}

            <ol aria-label="Statut de la semaine" className="grid list-none gap-2 rounded-2xl border border-slate-200 bg-white px-5 py-4" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(120px, 1fr))' }}>
                {FLOW.map((s, i) => (
                    <li key={s} className="flex items-center gap-2">
                        <span aria-hidden="true" className={cx('flex size-7 flex-none items-center justify-center rounded-full text-[13px] font-extrabold', i < stepIndex ? 'bg-green-100 text-green-700' : i === stepIndex ? 'bg-navy text-white' : 'border border-dashed border-slate-400 bg-slate-100 text-slate-500')}>
                            {i < stepIndex ? '✓' : i + 1}
                        </span>
                        <span className={cx('text-[13px] font-bold', i > stepIndex && 'text-slate-500')}>{statuses[s]}</span>
                    </li>
                ))}
            </ol>

            <Tiles>
                <Tile label="Total prévu" value={F(summary.planned_total)} sub={`${summary.lines.length} rubriques`} />
                <Tile label="Reliquat global reporté" value={signedF(summary.carryover_total)} sub="Clôture de la semaine précédente" valueClass={summary.carryover_total < 0 ? 'text-red-700' : 'text-green-700'} />
                <Tile label="Total validé" value={F(summary.validated_total)} sub={summary.pending_lines ? `${summary.pending_lines} rubrique(s) en attente` : 'Seul le validé compte (RG-08)'} />
                <Tile label="Complément à décaisser" value={F(summary.complement)} sub={`Validé − reliquat · reste ${F(summary.remaining_to_disburse)}`} />
                <Tile label="Fonds disponibles" value={F(summary.available_funds)} sub="Reliquat + reçu confirmé (RG-09)" highlight />
            </Tiles>

            <Section title="Rubriques budgétaires" bodyClassName="overflow-x-auto">
                <table className="t min-w-[1000px]">
                    <thead>
                        <tr>
                            <th scope="col" style={{ width: '24%' }}>Rubrique</th>
                            <th scope="col" className="num" style={{ width: '13%' }}>Montant prévu</th>
                            <th scope="col" className="num" style={{ width: '12%' }}>Reliquat reporté</th>
                            <th scope="col" className="num" style={{ width: '12%' }}>Montant validé</th>
                            <th scope="col" style={{ width: '15%' }}>Décision</th>
                            <th scope="col" className="num" style={{ width: '12%' }}>Dépensé</th>
                            <th scope="col" className="num" style={{ width: '12%' }}>Reliquat</th>
                        </tr>
                    </thead>
                    <tbody>
                        {summary.lines.map((l) => (
                            <LineRow key={l.id} line={l} editable={isOm && week.editable} />
                        ))}
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row">Total</th>
                            <td className="num">{F(summary.planned_total)}</td>
                            <td className="num">{signedF(summary.carryover_total)}</td>
                            <td className="num">{F(summary.validated_total)}</td>
                            <td>
                                <br />
                            </td>
                            <td className="num">{F(summary.spent_total)}</td>
                            <td className={cx('num', summary.global_reliquat < 0 && 'text-red-700')}>{signedF(summary.global_reliquat)}</td>
                        </tr>
                    </tfoot>
                </table>
            </Section>

            <div className="grid gap-5" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(340px, 1fr))' }}>
                <Section title="Annexe d'approvisionnement" actions={<Link href="/annexe-approvisionnement" className="text-[13px] font-semibold text-navy">Ouvrir</Link>} bodyClassName="flex flex-col gap-3 p-5">
                    <div className="grid grid-cols-3 gap-2">
                        {Object.entries(supply.by_category).map(([k, n]) => (
                            <div key={k} className="flex flex-col rounded-xl bg-slate-50 p-2.5">
                                <span className="text-xl font-extrabold">{n}</span>
                                <span className="text-xs font-semibold text-slate-600">{CAT_LABEL[k]}</span>
                            </div>
                        ))}
                    </div>
                    <dl className="flex flex-col gap-2 text-sm">
                        <Row k="Coûts estimés des courses" v={F(supply.estimated)} />
                        <Row k="Forfaits approvisionnement prévus" v={F(supply.allowances)} />
                        <Row k="Divers / imprévus" v={F(supply.misc)} />
                        <Row k="Total de l'annexe" v={F(supply.total)} strong />
                    </dl>
                </Section>

                <Section title="Annexe du bureau" actions={<Link href="/annexe-bureau" className="text-[13px] font-semibold text-navy">Ouvrir</Link>} bodyClassName="flex flex-col p-5">
                    {officeNeeds.length === 0 && <p className="text-sm text-slate-600">Aucun besoin saisi.</p>}
                    {officeNeeds.map((n, i) => (
                        <div key={i} className="flex justify-between gap-2 border-b border-slate-100 py-2 text-sm">
                            <div className="flex flex-col">
                                <span className={cx('font-semibold', n.status === 'deferred' && 'text-slate-500 line-through')}>{n.label}</span>
                                <span className="text-xs text-slate-600">{n.category}</span>
                            </div>
                            <span className={cx('font-semibold tabular-nums', n.status === 'deferred' && 'text-slate-500 line-through')}>{F(n.amount)}</span>
                        </div>
                    ))}
                </Section>

                <Section title="Décaissements" bodyClassName="flex flex-col gap-3 p-5">
                    {disbursements.length === 0 && <p className="text-sm text-slate-600">Aucun décaissement pour l'instant.</p>}
                    {disbursements.map((d) => (
                        <div key={d.id} className="flex flex-col gap-1.5 rounded-xl border border-slate-200 p-3">
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-base font-extrabold">{F(d.amount)}</span>
                                <Pill tone={d.confirmed_at ? 'green' : 'orange'}>{d.confirmed_at ? 'Réception confirmée' : 'À confirmer'}</Pill>
                            </div>
                            <span className="text-[13px] text-slate-600">
                                {d.paid_on} · {d.mode}
                                {d.reference && ` · réf. ${d.reference}`}
                            </span>
                            {d.confirmed_at ? (
                                <span className="text-xs text-slate-600">
                                    Confirmé par {d.confirmer} le {d.confirmed_at}
                                </span>
                            ) : (
                                isOm && (
                                    <Button size="sm" variant="soft" className="self-start" onClick={() => router.post(`/decaissements/${d.id}/confirmer`, {}, { preserveScroll: true })}>
                                        Confirmer la réception des fonds
                                    </Button>
                                )
                            )}
                        </div>
                    ))}
                    <div className="flex flex-col gap-2 rounded-xl border border-orange-200 bg-orange-50 p-3">
                        <div className="flex justify-between text-sm">
                            <span className="font-semibold">Reste à décaisser</span>
                            <strong className={summary.remaining_to_disburse ? 'text-orange-700' : 'text-green-700'}>{F(summary.remaining_to_disburse)}</strong>
                        </div>
                        <Progress value={summary.disbursed} max={summary.complement || 1} tone="orange" />
                        <span className="text-xs text-slate-600">
                            {F(summary.disbursed)} décaissés sur {F(summary.complement)}
                        </span>
                    </div>
                </Section>
            </div>

            <ProposeModal open={propose} onClose={() => setPropose(false)} week={week} />
        </AppLayout>
    );
}

function LineRow({ line, editable }) {
    const [value, setValue] = useState(line.planned);
    const canEdit = editable && !line.computed && line.category !== 'appro' && line.category !== 'bureau';
    const save = () => value !== line.planned && router.patch(`/rubriques/${line.id}`, { planned_amount: value || 0 }, { preserveScroll: true });

    return (
        <tr className={line.decision === 'pending' && !editable ? 'bg-orange-50/50' : undefined}>
            <th scope="row" className="font-normal">
                <div className="flex flex-col gap-0.5">
                    <span className="font-bold">{line.label}</span>
                    <span className="text-xs text-slate-600">
                        {line.computed ? "Total de l'annexe" : line.category === 'maintenance' ? 'Enveloppe fixe hebdomadaire' : line.category === 'custom' ? 'Rubrique ajoutée' : 'Montant libre'}
                        {line.requires_detail && ' · bilan détaillé requis'}
                    </span>
                </div>
            </th>
            <td className="num">
                {canEdit ? (
                    <MoneyInput aria-label={`Montant prévu ${line.label}`} value={value} onChange={setValue} onBlur={save} className="ml-auto min-h-9 w-36" />
                ) : (
                    F(line.planned)
                )}
            </td>
            <td className={cx('num font-semibold', line.carryover < 0 ? 'text-red-700' : line.carryover > 0 ? 'text-green-700' : 'text-slate-500')}>{signedF(line.carryover)}</td>
            <td className="num font-bold">{line.validated === null ? '—' : F(line.validated)}</td>
            <td>
                <div className="flex flex-col items-start gap-1">
                    <Pill tone={DECISION_TONE[line.decision]}>{line.decision_label}</Pill>
                    {line.reason && <span className="text-xs text-slate-600">{line.reason}</span>}
                    {editable && line.category === 'custom' && (
                        <button type="button" className="text-xs font-semibold text-red-700 underline" onClick={() => router.delete(`/rubriques/${line.id}`, { preserveScroll: true })}>
                            Retirer
                        </button>
                    )}
                </div>
            </td>
            <td className="num">{fmt(line.spent)}</td>
            <td className={cx('num font-bold', line.reliquat < 0 ? 'text-red-700' : 'text-green-700')}>{line.validated === null ? '—' : signedF(line.reliquat)}</td>
        </tr>
    );
}

function ProposeModal({ open, onClose, week }) {
    const form = useForm({ label: '', amount: '', requires_detail: true });
    const submit = () =>
        form.post(`/budget/${week.id}/rubriques`, {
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
            title={week.editable ? 'Ajouter une rubrique' : 'Proposer une rubrique'}
            subtitle={week.editable ? 'Elle sera soumise avec le budget.' : 'Le Directeur Général la validera en cours de semaine.'}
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
            <Field label="Libellé" htmlFor="p-label" error={form.errors.label}>
                <Input id="p-label" value={form.data.label} onChange={(e) => form.setData('label', e.target.value)} placeholder="Ex. : Assurance flotte" />
            </Field>
            <Field label="Montant prévu (F CFA)" htmlFor="p-amount" error={form.errors.amount}>
                <MoneyInput id="p-amount" value={form.data.amount} onChange={(v) => form.setData('amount', v)} />
            </Field>
            <label className="flex min-h-11 items-center gap-2.5 text-sm">
                <input type="checkbox" className="size-5" checked={form.data.requires_detail} onChange={(e) => form.setData('requires_detail', e.target.checked)} />
                Bilan détaillé requis (chaque dépense doit être précisée)
            </label>
        </Modal>
    );
}

function Row({ k, v, strong }) {
    return (
        <div className={cx('flex justify-between gap-2', strong && 'border-t border-slate-200 pt-2')}>
            <dt className={strong ? 'font-bold' : 'text-slate-600'}>{k}</dt>
            <dd className={cx('tabular-nums', strong ? 'font-extrabold' : 'font-semibold')}>{v}</dd>
        </div>
    );
}
