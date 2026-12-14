import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { Alert, Button, Field, Input, Modal, MoneyInput, PageHeader, Pill, Progress, Section, Select, Tile, Tiles } from '@/Components/ui';
import { F, signedF } from '@/lib/format';

const SEVERITIES = { blocking: 'Immobilisant', minor: 'Non immobilisant' };
const TYPES = { repair: 'Réparation', service: 'Entretien' };

export default function Maintenance({ week, envelope, breakdowns, interventions, history, vehicles, fleet }) {
    const [declaring, setDeclaring] = useState(false);
    const [intervening, setIntervening] = useState(null);
    const open = breakdowns.filter((b) => b.open);

    return (
        <AppLayout title="Maintenance & pannes">
            <PageHeader
                title="Maintenance & pannes"
                subtitle="Déclaration des pannes, interventions et enveloppe Maintenance de la semaine"
                actions={
                    <>
                        <Button variant="danger-outline" onClick={() => setDeclaring(true)}>
                            Déclarer une panne
                        </Button>
                        {week?.spendable && <Button onClick={() => setIntervening({})}>+ Intervention</Button>}
                    </>
                }
            />

            {open.some((b) => b.impacted > 0) && (
                <Alert tone="red" title="Courses impactées par une panne">
                    {open
                        .filter((b) => b.impacted)
                        .map((b) => `${b.vehicle} : ${b.impacted} course(s) planifiée(s) à réaffecter`)
                        .join(' · ')}
                </Alert>
            )}

            <Tiles>
                <Tile label="Flotte disponible" value={`${fleet.total - fleet.down} / ${fleet.total}`} sub={`${fleet.down} véhicule(s) immobilisé(s)`} valueClass={fleet.down ? 'text-orange-700' : 'text-green-700'} />
                <Tile label="Pannes en cours" value={open.length} sub={`${open.filter((b) => b.severity === 'blocking').length} immobilisante(s)`} />
                {envelope ? (
                    <>
                        <Tile label="Enveloppe Maintenance" value={F(envelope.validated)} sub={week ? `Validée pour ${week.code}` : ''} />
                        <Tile label="Reste de l'enveloppe" value={signedF(envelope.reliquat)} valueClass={envelope.reliquat < 0 ? 'text-red-700' : 'text-green-700'} sub={`${F(envelope.spent)} dépensés`} highlight />
                    </>
                ) : (
                    <Tile label="Enveloppe Maintenance" value="—" sub="Aucune semaine" />
                )}
            </Tiles>
            {envelope && envelope.validated > 0 && <Progress value={envelope.spent} max={envelope.validated} tone={envelope.reliquat < 0 ? 'red' : 'navy'} />}

            <Section title="Pannes" bodyClassName="overflow-x-auto">
                <table className="t min-w-[900px]">
                    <thead>
                        <tr>
                            <th scope="col" style={{ width: '12%' }}>Véhicule</th>
                            <th scope="col" style={{ width: '30%' }}>Description</th>
                            <th scope="col" style={{ width: '14%' }}>Gravité</th>
                            <th scope="col" style={{ width: '22%' }}>Période</th>
                            <th scope="col" style={{ width: '22%' }}>
                                <br />
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {breakdowns.length === 0 && (
                            <tr>
                                <td colSpan={5} className="py-6 text-center text-sm text-slate-600">
                                    Aucune panne récente.
                                </td>
                            </tr>
                        )}
                        {breakdowns.map((b) => (
                            <tr key={b.id} className={b.open && b.severity === 'blocking' ? 'bg-red-50/60' : undefined}>
                                <th scope="row">{b.vehicle}</th>
                                <td>
                                    <div className="flex flex-col">
                                        <span className="font-semibold">{b.description}</span>
                                        {b.garage && <span className="text-xs text-slate-600">{b.garage}</span>}
                                    </div>
                                </td>
                                <td>
                                    <Pill tone={b.severity === 'blocking' ? 'red' : 'orange'}>{b.severity_label}</Pill>
                                </td>
                                <td className="text-[13px]">
                                    {b.started_at} → {b.ended_at ?? <strong className="text-red-700">en cours</strong>}
                                    <span className="block text-xs text-slate-600">{b.days} jour(s)</span>
                                </td>
                                <td className="text-right">
                                    <div className="flex justify-end gap-1.5">
                                        {week?.spendable && (
                                            <Button size="sm" variant="secondary" onClick={() => setIntervening({ vehicle_id: b.vehicle_id, breakdown_id: b.id })}>
                                                Intervention
                                            </Button>
                                        )}
                                        {b.open && (
                                            <Button size="sm" variant="success" onClick={() => router.post(`/pannes/${b.id}/fin`, {}, { preserveScroll: true })}>
                                                Remise en service
                                            </Button>
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Section>

            <div className="flex flex-wrap items-start gap-5">
                <Section title={`Interventions${week ? ` · ${week.code}` : ''}`} className="min-w-0 flex-[999_1_560px]" bodyClassName="px-5 py-1">
                    {interventions.length === 0 && <p className="py-4 text-sm text-slate-600">Aucune intervention cette semaine.</p>}
                    {interventions.map((i) => (
                        <div key={i.id} className="grid items-center gap-3 border-b border-slate-100 py-3 text-sm last:border-0" style={{ gridTemplateColumns: '60px 100px 1.6fr 120px 140px 70px' }}>
                            <span className="text-slate-600">{i.date}</span>
                            <strong>{i.vehicle}</strong>
                            <span>
                                <span className="font-semibold">{i.parts}</span>
                                <span className="block text-xs text-slate-600">
                                    {i.type_label} · pièces {F(i.parts_amount)} + main-d'œuvre {F(i.labor)}
                                    {i.provider && ` · ${i.provider}`}
                                </span>
                            </span>
                            <span className="text-right font-extrabold tabular-nums">{F(i.total)}</span>
                            <span className="text-right">{i.receipt ? <a href={i.receipt} target="_blank" rel="noreferrer"><Pill tone="green">Justificatif</Pill></a> : <Pill tone="red">Sans justificatif</Pill>}</span>
                            <span className="text-right">
                                {week?.spendable && (
                                    <button type="button" className="text-xs font-bold text-red-700" onClick={() => router.delete(`/interventions/${i.id}`, { preserveScroll: true })}>
                                        Supprimer
                                    </button>
                                )}
                            </span>
                        </div>
                    ))}
                </Section>
                <Section title="Historique 12 semaines" subtitle="Par véhicule, du plus coûteux au moins coûteux" className="min-w-0 flex-[1_1_320px]" bodyClassName="px-5 py-1">
                    {history.length === 0 && <p className="py-4 text-sm text-slate-600">Aucune donnée.</p>}
                    {history.map((h) => (
                        <div key={h.vehicle} className="flex justify-between gap-2 border-b border-slate-100 py-2.5 text-sm last:border-0">
                            <span>
                                <strong>{h.vehicle}</strong>
                                <span className="block text-xs text-slate-600">
                                    {h.breakdowns} panne(s) · {h.days} jour(s) d'arrêt
                                </span>
                            </span>
                            <strong>{F(h.cost)}</strong>
                        </div>
                    ))}
                </Section>
            </div>

            <DeclareModal open={declaring} onClose={() => setDeclaring(false)} vehicles={vehicles} />
            <InterventionModal initial={intervening} onClose={() => setIntervening(null)} week={week} vehicles={vehicles} breakdowns={breakdowns} />
        </AppLayout>
    );
}

function nowLocal() {
    const d = new Date();
    d.setMinutes(d.getMinutes() - d.getTimezoneOffset());
    return d.toISOString().slice(0, 16);
}

function DeclareModal({ open, onClose, vehicles }) {
    const form = useForm({ vehicle_id: '', started_at: nowLocal(), severity: 'blocking', description: '', garage: '' });
    if (!open) return null;
    return (
        <Modal
            open
            onClose={onClose}
            title="Déclarer une panne"
            subtitle="Une panne immobilisante rend le véhicule indisponible : aucune course ne peut y être planifiée (RG-04)"
            footer={
                <>
                    <Button variant="secondary" onClick={onClose}>
                        Annuler
                    </Button>
                    <Button
                        variant="danger"
                        disabled={form.processing}
                        onClick={() =>
                            form.post('/pannes', {
                                preserveScroll: true,
                                onSuccess: () => {
                                    form.reset();
                                    onClose();
                                },
                            })
                        }
                    >
                        Déclarer
                    </Button>
                </>
            }
        >
            <div className="grid grid-cols-2 gap-3">
                <Field label="Véhicule" htmlFor="b-v" error={form.errors.vehicle_id}>
                    <Select id="b-v" value={form.data.vehicle_id} onChange={(e) => form.setData('vehicle_id', e.target.value)}>
                        <option value="">Choisir…</option>
                        {vehicles.map((v) => (
                            <option key={v.id} value={v.id}>
                                {v.plate}
                                {v.status === 'broken' ? ' · déjà en panne' : ''}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Début" htmlFor="b-s" error={form.errors.started_at}>
                    <Input id="b-s" type="datetime-local" value={form.data.started_at} onChange={(e) => form.setData('started_at', e.target.value)} />
                </Field>
            </div>
            <Field label="Gravité" htmlFor="b-g">
                <Select id="b-g" value={form.data.severity} onChange={(e) => form.setData('severity', e.target.value)}>
                    {Object.entries(SEVERITIES).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </Select>
            </Field>
            <Field label="Description" htmlFor="b-d" error={form.errors.description}>
                <Input id="b-d" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} placeholder="Ex. : boîte de vitesses" />
            </Field>
            <Field label="Garage (facultatif)" htmlFor="b-ga">
                <Input id="b-ga" value={form.data.garage} onChange={(e) => form.setData('garage', e.target.value)} />
            </Field>
        </Modal>
    );
}

function InterventionModal({ initial, onClose, week, vehicles, breakdowns }) {
    const { today } = usePage().props;
    const form = useForm({ vehicle_id: '', breakdown_id: '', date: today, type: 'repair', parts_label: '', parts_amount: '', labor_amount: '', provider: '', receipt: null });
    const [seeded, setSeeded] = useState(null);
    if (initial && seeded !== initial) {
        setSeeded(initial);
        form.setData({ ...form.data, vehicle_id: initial.vehicle_id ?? '', breakdown_id: initial.breakdown_id ?? '', type: initial.breakdown_id ? 'repair' : form.data.type });
    }
    if (!initial || !week) return null;
    const related = breakdowns.filter((b) => String(b.vehicle_id) === String(form.data.vehicle_id));
    const total = (Number(form.data.parts_amount) || 0) + (Number(form.data.labor_amount) || 0);

    return (
        <Modal
            open
            onClose={onClose}
            title="Enregistrer une intervention"
            subtitle="Imputée à la rubrique Maintenance de la semaine"
            wide
            footer={
                <>
                    <Button variant="secondary" onClick={onClose}>
                        Annuler
                    </Button>
                    <Button
                        disabled={form.processing}
                        onClick={() =>
                            form
                                .transform((d) => ({ ...d, breakdown_id: d.breakdown_id || '', parts_amount: d.parts_amount || 0, labor_amount: d.labor_amount || 0 }))
                                .post(`/maintenance/${week.id}/interventions`, {
                                    forceFormData: true,
                                    preserveScroll: true,
                                    onSuccess: () => {
                                        form.reset();
                                        onClose();
                                    },
                                })
                        }
                    >
                        Enregistrer · {F(total)}
                    </Button>
                </>
            }
        >
            <div className="grid grid-cols-2 gap-3">
                <Field label="Véhicule" htmlFor="i-v" error={form.errors.vehicle_id}>
                    <Select id="i-v" value={form.data.vehicle_id} onChange={(e) => form.setData({ ...form.data, vehicle_id: e.target.value, breakdown_id: '' })}>
                        <option value="">Choisir…</option>
                        {vehicles.map((v) => (
                            <option key={v.id} value={v.id}>
                                {v.plate}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Panne liée" htmlFor="i-b">
                    <Select id="i-b" value={form.data.breakdown_id} onChange={(e) => form.setData('breakdown_id', e.target.value)}>
                        <option value="">Aucune (entretien)</option>
                        {related.map((b) => (
                            <option key={b.id} value={b.id}>
                                {b.description} · {b.started_at.slice(0, 10)}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Date" htmlFor="i-d" error={form.errors.date}>
                    <Input id="i-d" type="date" value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} />
                </Field>
                <Field label="Type" htmlFor="i-t">
                    <Select id="i-t" value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>
                        {Object.entries(TYPES).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Pièces / travaux" htmlFor="i-p" error={form.errors.parts_label} className="col-span-2">
                    <Input id="i-p" value={form.data.parts_label} onChange={(e) => form.setData('parts_label', e.target.value)} placeholder="Ex. : kit d'embrayage" />
                </Field>
                <Field label="Montant des pièces" htmlFor="i-pa" error={form.errors.parts_amount}>
                    <MoneyInput id="i-pa" value={form.data.parts_amount} onChange={(v) => form.setData('parts_amount', v)} />
                </Field>
                <Field label="Main-d'œuvre" htmlFor="i-l" error={form.errors.labor_amount}>
                    <MoneyInput id="i-l" value={form.data.labor_amount} onChange={(v) => form.setData('labor_amount', v)} />
                </Field>
                <Field label="Prestataire" htmlFor="i-pr">
                    <Input id="i-pr" value={form.data.provider} onChange={(e) => form.setData('provider', e.target.value)} />
                </Field>
                <Field label="Facture / justificatif" htmlFor="i-r" error={form.errors.receipt}>
                    <input id="i-r" type="file" accept=".jpg,.jpeg,.png,.pdf" onChange={(e) => form.setData('receipt', e.target.files[0])} className="text-sm" />
                </Field>
            </div>
        </Modal>
    );
}
