import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { Alert, Button, Empty, Field, Icon, Modal, PageHeader, Pill, Section, Textarea, Tile, Tiles, STATUS_TONES, cx } from '@/Components/ui';
import { F, pct, signedF } from '@/lib/format';

export default function Closing({ week, checks, summary }) {
    const { auth } = usePage().props;
    const isDg = auth.user.role === 'dg';
    const [reopening, setReopening] = useState(false);
    const closeForm = useForm({ comment: '' });

    if (!week) {
        return (
            <AppLayout title="Clôture hebdomadaire">
                <Empty title="Aucune semaine" />
            </AppLayout>
        );
    }

    const blocking = checks.filter((c) => c.blocking && !c.ok);
    const overrun = summary.lines.some((l) => l.reliquat < 0);
    const lines = summary.lines.filter((l) => l.decision !== 'rejected');

    return (
        <AppLayout title="Clôture hebdomadaire">
            <PageHeader
                title={`Clôture · ${week.code}`}
                subtitle={`Contrôles, reliquats et report sur ${week.next ?? 'la semaine suivante'}`}
                actions={<Pill tone={STATUS_TONES[week.status] ?? 'gray'}>{week.status_label}</Pill>}
            />

            {week.status === 'cloturee' && (
                <Alert
                    tone="green"
                    title={`Semaine clôturée le ${week.closed_at}${week.closer ? ` par ${week.closer}` : ''}`}
                    action={
                        isDg && (
                            <Button size="sm" variant="secondary" onClick={() => setReopening(true)}>
                                Rouvrir la semaine
                            </Button>
                        )
                    }
                >
                    {week.closing_comment ?? 'Les reliquats ont été reportés sur la semaine suivante.'}
                </Alert>
            )}
            {['brouillon', 'soumise', 'rejetee'].includes(week.status) && <Alert tone="blue">La clôture est possible une fois le budget validé et la semaine en cours.</Alert>}

            <Tiles>
                <Tile label="Fonds disponibles" value={F(summary.available_funds)} sub="Reliquat reporté + décaissements confirmés" />
                <Tile label="Total dépensé" value={F(summary.spent_total)} />
                <Tile label="Reliquat global" value={signedF(summary.global_reliquat)} valueClass={summary.global_reliquat < 0 ? 'text-red-700' : 'text-green-700'} sub="Fonds − dépenses" highlight />
                <Tile label="Points bloquants" value={blocking.length} valueClass={blocking.length ? 'text-red-700' : 'text-green-700'} sub={checks.length ? `${checks.filter((c) => c.ok).length} / ${checks.length} contrôles validés` : '—'} />
            </Tiles>

            {checks.length > 0 && (
                <Section title="Contrôles avant clôture" bodyClassName="px-5 py-1">
                    {checks.map((c) => (
                        <div key={c.key} className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 py-3 text-sm last:border-0">
                            <div className="flex items-start gap-3">
                                <span className={cx('mt-0.5 flex size-6 flex-none items-center justify-center rounded-full', c.ok ? 'bg-green-100 text-green-700' : c.blocking ? 'bg-red-100 text-red-700' : 'bg-orange-100 text-orange-700')}>
                                    <Icon name={c.ok ? 'ok' : 'close'} size={14} />
                                </span>
                                <div className="flex flex-col">
                                    <span className="font-semibold">
                                        {c.label}
                                        {!c.ok && !c.blocking && <span className="font-normal text-orange-700"> · non bloquant</span>}
                                    </span>
                                    <span className="text-xs text-slate-600">{c.detail}</span>
                                </div>
                            </div>
                            {!c.ok && c.href && (
                                <Link href={c.href} className="text-xs font-bold text-navy underline">
                                    Corriger
                                </Link>
                            )}
                        </div>
                    ))}
                </Section>
            )}

            <Section title="Reliquats par rubrique" subtitle="Reliquat = validé − dépensé · reporté rubrique par rubrique (RG-12)" bodyClassName="overflow-x-auto">
                <table className="t min-w-[860px]">
                    <thead>
                        <tr>
                            <th scope="col" style={{ width: '28%' }}>Rubrique</th>
                            <th scope="col" className="num" style={{ width: '16%' }}>Validé</th>
                            <th scope="col" className="num" style={{ width: '16%' }}>Dépensé</th>
                            <th scope="col" className="num" style={{ width: '12%' }}>Taux</th>
                            <th scope="col" className="num" style={{ width: '16%' }}>Reliquat</th>
                            <th scope="col" style={{ width: '12%' }}>
                                <br />
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {lines.map((l) => (
                            <tr key={l.id} className={l.reliquat < 0 ? 'bg-red-50/60' : undefined}>
                                <th scope="row">{l.label}</th>
                                <td className="num">{F(l.validated ?? 0)}</td>
                                <td className="num">{F(l.spent)}</td>
                                <td className="num">{pct(l.rate)}</td>
                                <td className={cx('num font-extrabold', l.reliquat < 0 ? 'text-red-700' : 'text-green-700')}>{signedF(l.reliquat)}</td>
                                <td>{l.reliquat < 0 && <Pill tone="red">Dépassement</Pill>}</td>
                            </tr>
                        ))}
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row">Total</th>
                            <td className="num">{F(summary.validated_total)}</td>
                            <td className="num">{F(summary.spent_total)}</td>
                            <td>
                                <br />
                            </td>
                            <td className="num">{signedF(lines.reduce((a, l) => a + l.reliquat, 0))}</td>
                            <td>
                                <br />
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </Section>

            {['validee', 'decaissee', 'en_cours'].includes(week.status) && !isDg && (
                <div className="flex justify-end">
                    <Button disabled={blocking.length > 0} onClick={() => router.post(`/cloture/${week.id}/preparer`, {}, { preserveScroll: true })}>
                        Préparer la clôture et l'envoyer au DG
                    </Button>
                </div>
            )}
            {['validee', 'decaissee', 'en_cours'].includes(week.status) && isDg && <Alert tone="blue">La préparation de la clôture est faite par l'Office Manager.</Alert>}

            {week.status === 'en_cloture' && !isDg && <Alert tone="orange">Clôture préparée · en attente de validation par le Directeur Général.</Alert>}
            {week.status === 'en_cloture' && isDg && (
                <Section title="Valider la clôture">
                    <div className="flex flex-col gap-3">
                        <Field label={overrun ? 'Commentaire (obligatoire : une rubrique est en dépassement)' : 'Commentaire (facultatif)'} htmlFor="cl-c" error={closeForm.errors.comment}>
                            <Textarea id="cl-c" rows={3} value={closeForm.data.comment} onChange={(e) => closeForm.setData('comment', e.target.value)} />
                        </Field>
                        <div className="flex justify-end gap-2">
                            <Button variant="secondary" onClick={() => router.post(`/cloture/${week.id}/renvoyer`, {}, { preserveScroll: true })}>
                                Renvoyer à l'Office Manager
                            </Button>
                            <Button variant="success" disabled={closeForm.processing || (overrun && !closeForm.data.comment.trim())} onClick={() => closeForm.post(`/cloture/${week.id}/valider`, { preserveScroll: true })}>
                                Clôturer {week.code} et reporter les reliquats
                            </Button>
                        </div>
                    </div>
                </Section>
            )}

            <ReopenModal open={reopening} onClose={() => setReopening(false)} week={week} />
        </AppLayout>
    );
}

function ReopenModal({ open, onClose, week }) {
    const form = useForm({ reason: '' });
    if (!open) return null;
    return (
        <Modal
            open
            onClose={onClose}
            title={`Rouvrir ${week.code}`}
            subtitle="La réouverture est tracée dans le journal d'audit"
            footer={
                <>
                    <Button variant="secondary" onClick={onClose}>
                        Annuler
                    </Button>
                    <Button variant="danger" disabled={!form.data.reason.trim() || form.processing} onClick={() => form.post(`/cloture/${week.id}/rouvrir`, { preserveScroll: true, onSuccess: onClose })}>
                        Rouvrir
                    </Button>
                </>
            }
        >
            <Field label="Motif (obligatoire)" htmlFor="ro-r" error={form.errors.reason}>
                <Textarea id="ro-r" rows={3} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
            </Field>
        </Modal>
    );
}
