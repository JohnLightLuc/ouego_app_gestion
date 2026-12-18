import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { Button, Drawer, Field, Input, MoneyInput, PageHeader, Pill, Section, Select, cx } from '@/Components/ui';
import { F, dateFr } from '@/lib/format';

const opts = (map) => (Array.isArray(map) ? map.map((v) => [v, v]) : Object.entries(map));
const ALERT = { expired: ['red', 'Expiré'], soon: ['orange', 'Bientôt'] };

function due(date, alert) {
    if (!date) return '—';
    return (
        <span className="flex flex-wrap items-center gap-1.5">
            {dateFr(date)}
            {alert && <Pill tone={ALERT[alert][0]}>{ALERT[alert][1]}</Pill>}
        </span>
    );
}

/** Colonnes et champs de chaque référentiel. */
function config(enums, data) {
    const drivers = data.drivers.filter((d) => !d.archived).map((d) => [d.id, d.name]);
    const clients = data.clients.filter((c) => !c.archived).map((c) => [c.id, c.name]);
    return {
        vehicles: {
            label: 'Véhicules',
            singular: 'véhicule',
            title: (r) => r.plate,
            columns: [
                ['Immatriculation', (r) => <strong>{r.plate}</strong>],
                ['Type · capacité', (r) => `${r.type}${r.capacity ? ` · ${r.capacity}` : ''}`],
                ['Mode', (r) => enums.vehicleModes[r.mode]],
                ['Chauffeur', (r) => r.driver ?? '—'],
                ['Objectif hebdo · location', (r) => (r.mode === 'location' ? `${F(r.rental_daily_rate)} / jour · ${r.rental_client ?? '—'}` : r.weekly_target ? F(r.weekly_target) : '—'), 'num'],
                ['Visite technique', (r) => due(r.inspection_due_on, r.inspection_alert)],
                ['Assurance', (r) => due(r.insurance_due_on, r.insurance_alert)],
                ['État', (r) => <Pill tone={r.status === 'available' ? 'green' : r.status === 'broken' ? 'red' : 'gray'}>{enums.vehicleStatuses[r.status]}</Pill>],
            ],
            fields: [
                ['plate', 'Immatriculation'],
                ['type', 'Type (ex. : Benne 10 roues)'],
                ['capacity', 'Capacité'],
                ['mode', 'Mode d’exploitation', 'select', opts(enums.vehicleModes)],
                ['weekly_target', 'Objectif de recette hebdomadaire', 'money', null, (d) => d.mode === 'recette'],
                ['rental_client_id', 'Client du contrat de location', 'select', [['', 'Choisir…'], ...clients], (d) => d.mode === 'location'],
                ['rental_daily_rate', 'Montant journalier de location (selon le contrat)', 'money', null, (d) => d.mode === 'location'],
                ['driver_id', 'Chauffeur titulaire', 'select', [['', '—'], ...drivers]],
                ['status', 'État', 'select', opts(enums.vehicleStatuses)],
                ['inspection_due_on', 'Prochaine visite technique', 'date'],
                ['insurance_due_on', 'Échéance assurance', 'date'],
            ],
            defaults: { mode: Object.keys(enums.vehicleModes)[0], status: Object.keys(enums.vehicleStatuses)[0] },
        },
        drivers: {
            label: 'Chauffeurs',
            singular: 'chauffeur',
            title: (r) => r.name,
            columns: [
                ['Nom', (r) => <strong>{r.name}</strong>],
                ['Téléphone', (r) => r.phone ?? '—'],
                ['Permis', (r) => r.license_no ?? '—'],
                ['Expiration du permis', (r) => due(r.license_expires_on, r.license_alert)],
                ['Rémunération', (r) => enums.payModes[r.pay_mode]],
                ['Actif', (r) => <Pill tone={r.is_active ? 'green' : 'gray'}>{r.is_active ? 'Oui' : 'Non'}</Pill>],
            ],
            fields: [
                ['name', 'Nom complet'],
                ['phone', 'Téléphone'],
                ['license_no', 'N° de permis'],
                ['license_expires_on', 'Expiration du permis', 'date'],
                ['pay_mode', 'Mode de rémunération', 'select', opts(enums.payModes)],
                ['is_active', 'Actif', 'checkbox'],
            ],
            defaults: { pay_mode: Object.keys(enums.payModes)[0], is_active: true },
        },
        quarries: {
            label: 'Carrières',
            singular: 'carrière',
            title: (r) => r.name,
            columns: [
                ['Nom', (r) => <strong>{r.name}</strong>],
                ['Localisation', (r) => r.location ?? '—'],
                ['Contact', (r) => r.contact ?? '—'],
                ['Produits', (r) => r.goods ?? '—'],
            ],
            fields: [
                ['name', 'Nom'],
                ['location', 'Localisation'],
                ['contact', 'Contact'],
                ['goods', 'Produits disponibles'],
            ],
            defaults: {},
        },
        goods: {
            label: 'Marchandises',
            singular: 'marchandise',
            title: (r) => r.label,
            columns: [
                ['Libellé', (r) => <strong>{r.label}</strong>],
                ['Unité', (r) => r.unit],
                ['Catégorie carburant', (r) => enums.fuelCategories[r.fuel_category]],
            ],
            fields: [
                ['label', 'Libellé'],
                ['unit', 'Unité', 'select', opts(enums.units)],
                ['fuel_category', 'Catégorie de forfait carburant', 'select', opts(enums.fuelCategories)],
            ],
            defaults: { unit: opts(enums.units)[0]?.[0], fuel_category: Object.keys(enums.fuelCategories)[0] },
        },
        clients: {
            label: 'Clients',
            singular: 'client',
            title: (r) => r.name,
            columns: [
                ['Nom', (r) => <strong>{r.name}</strong>],
                ['Type', (r) => enums.clientTypes[r.type]],
                ['Téléphone', (r) => r.phone ?? '—'],
                ['Adresse', (r) => r.address ?? '—'],
            ],
            fields: [
                ['name', 'Nom'],
                ['type', 'Type', 'select', opts(enums.clientTypes)],
                ['phone', 'Téléphone'],
                ['address', 'Adresse'],
            ],
            defaults: { type: Object.keys(enums.clientTypes)[0] },
        },
        sites: {
            label: 'Chantiers',
            singular: 'chantier',
            title: (r) => r.name,
            columns: [
                ['Chantier', (r) => <strong>{r.name}</strong>],
                ['Client', (r) => r.client],
                ['Localisation', (r) => r.location ?? '—'],
                ['Contact', (r) => r.contact ?? '—'],
                ['Statut', (r) => <Pill tone={r.status === 'open' ? 'green' : 'gray'}>{enums.siteStatuses[r.status]}</Pill>],
            ],
            fields: [
                ['name', 'Nom du chantier'],
                ['client_id', 'Client', 'select', [['', 'Choisir…'], ...clients]],
                ['location', 'Localisation'],
                ['contact', 'Contact sur place'],
                ['status', 'Statut', 'select', opts(enums.siteStatuses)],
            ],
            defaults: { status: Object.keys(enums.siteStatuses)[0] },
        },
        fees: {
            label: 'Types de frais',
            singular: 'type de frais',
            title: (r) => r.label,
            columns: [
                ['Libellé', (r) => <strong>{r.label}</strong>],
                ['Montant par défaut', (r) => (r.default_amount ? F(r.default_amount) : '—'), 'num'],
            ],
            fields: [
                ['label', 'Libellé'],
                ['default_amount', 'Montant par défaut', 'money'],
            ],
            defaults: {},
        },
    };
}

const TABS = ['vehicles', 'drivers', 'quarries', 'goods', 'clients', 'sites', 'fees', 'routes'];

export default function References(props) {
    const { tab: initialTab, enums, canArchive } = props;
    const [tab, setTab] = useState(TABS.includes(initialTab) ? initialTab : 'vehicles');
    const [editing, setEditing] = useState(null);
    const [showArchived, setShowArchived] = useState(false);
    const cfg = config(enums, props);
    const change = (t) => {
        setTab(t);
        setShowArchived(false);
        window.history.replaceState(window.history.state, '', `/referentiels?tab=${t}`);
    };

    return (
        <AppLayout title="Référentiels">
            <PageHeader title="Référentiels" subtitle="Données de base utilisées dans les listes de sélection · un élément utilisé est archivé, jamais supprimé" actions={<Button onClick={() => setEditing({ type: tab, row: null })}>+ Ajouter</Button>} />
            <nav aria-label="Référentiels" className="flex flex-wrap gap-1.5">
                {TABS.map((t) => (
                    <button key={t} type="button" onClick={() => change(t)} aria-current={tab === t ? 'page' : undefined} className={cx('min-h-10 rounded-[10px] border px-3.5 text-sm font-semibold', tab === t ? 'border-navy bg-navy text-white' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50')}>
                        {t === 'routes' ? 'Modèles de trajet' : cfg[t].label}
                        <span className={cx('ml-1.5 text-xs', tab === t ? 'text-sky-100' : 'text-slate-400')}>{props[t].filter((r) => !r.archived).length}</span>
                    </button>
                ))}
            </nav>

            {tab === 'routes' ? (
                <RoutesTable routes={props.routes} onEdit={(row) => setEditing({ type: 'routes', row })} />
            ) : (
                <RefTable cfg={cfg[tab]} type={tab} rows={props[tab]} canArchive={canArchive} showArchived={showArchived} setShowArchived={setShowArchived} onEdit={(row) => setEditing({ type: tab, row })} />
            )}

            {editing && editing.type !== 'routes' && <RefForm key={`${editing.type}-${editing.row?.id ?? 'new'}`} type={editing.type} cfg={cfg[editing.type]} row={editing.row} onClose={() => setEditing(null)} />}
            {editing && editing.type === 'routes' && <RouteForm key={editing.row?.id ?? 'new'} row={editing.row} quarries={props.quarries.filter((q) => !q.archived)} sites={props.sites.filter((s) => !s.archived)} feeTypes={props.fees.filter((f) => !f.archived)} onClose={() => setEditing(null)} />}
        </AppLayout>
    );
}

function RefTable({ cfg, type, rows, canArchive, showArchived, setShowArchived, onEdit }) {
    const archivedCount = rows.filter((r) => r.archived).length;
    const shown = rows.filter((r) => showArchived || !r.archived);
    return (
        <Section
            title={cfg.label}
            actions={
                archivedCount > 0 && (
                    <label className="flex items-center gap-2 text-[13px] text-slate-600">
                        <input type="checkbox" checked={showArchived} onChange={(e) => setShowArchived(e.target.checked)} className="size-4" />
                        Afficher les archivés ({archivedCount})
                    </label>
                )
            }
            bodyClassName="overflow-x-auto"
        >
            <table className="t min-w-[900px]">
                <thead>
                    <tr>
                        {cfg.columns.map(([label, , cls]) => (
                            <th key={label} scope="col" className={cls}>
                                {label}
                            </th>
                        ))}
                        <th scope="col" style={{ width: '150px' }}>
                            <br />
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {shown.length === 0 && (
                        <tr>
                            <td colSpan={cfg.columns.length + 1} className="py-6 text-center text-sm text-slate-600">
                                Aucun élément.
                            </td>
                        </tr>
                    )}
                    {shown.map((r) => (
                        <tr key={r.id} className={r.archived ? 'opacity-55' : undefined}>
                            {cfg.columns.map(([label, render, cls]) => (
                                <td key={label} className={cls}>
                                    {render(r)}
                                </td>
                            ))}
                            <td className="text-right">
                                <div className="flex justify-end gap-3 text-xs font-bold">
                                    {!r.archived && (
                                        <button type="button" className="text-navy" onClick={() => onEdit(r)}>
                                            Modifier
                                        </button>
                                    )}
                                    {canArchive && (
                                        <button type="button" className={r.archived ? 'text-green-700' : 'text-red-700'} onClick={() => router.post(`/referentiels/${type}/${r.id}/archiver`, {}, { preserveScroll: true })}>
                                            {r.archived ? 'Restaurer' : 'Archiver'}
                                        </button>
                                    )}
                                </div>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </Section>
    );
}

function RefForm({ type, cfg, row, onClose }) {
    const initial = {};
    cfg.fields.forEach(([key, , kind]) => {
        initial[key] = row ? (row[key] ?? (kind === 'checkbox' ? false : '')) : (cfg.defaults[key] ?? (kind === 'checkbox' ? false : ''));
    });
    const form = useForm(initial);
    const submit = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        form.transform((d) => Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v === '' ? null : v])));
        row ? form.patch(`/referentiels/${type}/${row.id}`, options) : form.post(`/referentiels/${type}`, options);
    };
    return (
        <Drawer
            open
            onClose={onClose}
            title={row ? `Modifier · ${cfg.title(row)}` : `Nouveau ${cfg.singular}`}
            footer={
                <>
                    <Button variant="secondary" onClick={onClose}>
                        Annuler
                    </Button>
                    <Button type="submit" form="ref-form" disabled={form.processing}>
                        Enregistrer
                    </Button>
                </>
            }
        >
            <form id="ref-form" onSubmit={submit} className="flex flex-col gap-3">
                {cfg.fields.map(([key, label, kind, options, show]) => {
                    if (show && !show(form.data)) return null;
                    const id = `rf-${key}`;
                    if (kind === 'checkbox') {
                        return (
                            <label key={key} className="flex items-center gap-2 text-sm font-semibold">
                                <input id={id} type="checkbox" checked={!!form.data[key]} onChange={(e) => form.setData(key, e.target.checked)} className="size-4" />
                                {label}
                            </label>
                        );
                    }
                    return (
                        <Field key={key} label={label} htmlFor={id} error={form.errors[key]}>
                            {kind === 'select' ? (
                                <Select id={id} value={form.data[key] ?? ''} onChange={(e) => form.setData(key, e.target.value)}>
                                    {options.map(([v, l]) => (
                                        <option key={v} value={v}>
                                            {l}
                                        </option>
                                    ))}
                                </Select>
                            ) : kind === 'money' ? (
                                <MoneyInput id={id} value={form.data[key]} onChange={(v) => form.setData(key, v)} />
                            ) : (
                                <Input id={id} type={kind === 'date' ? 'date' : 'text'} value={form.data[key] ?? ''} onChange={(e) => form.setData(key, e.target.value)} />
                            )}
                        </Field>
                    );
                })}
            </form>
        </Drawer>
    );
}

function RoutesTable({ routes, onEdit }) {
    return (
        <Section title="Modèles de trajet" subtitle="Frais de route types d'un trajet carrière → chantier · repris à la planification" bodyClassName="overflow-x-auto">
            <table className="t min-w-[800px]">
                <thead>
                    <tr>
                        <th scope="col">Carrière</th>
                        <th scope="col">Chantier</th>
                        <th scope="col">Frais</th>
                        <th scope="col" className="num">Total</th>
                        <th scope="col" style={{ width: '100px' }}>
                            <br />
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {routes.length === 0 && (
                        <tr>
                            <td colSpan={5} className="py-6 text-center text-sm text-slate-600">
                                Aucun modèle.
                            </td>
                        </tr>
                    )}
                    {routes.map((r) => (
                        <tr key={r.id}>
                            <th scope="row">{r.quarry}</th>
                            <td>{r.site}</td>
                            <td className="text-[13px] text-slate-600">{(r.fees ?? []).map((f) => `${f.label} ${F(f.amount)}`).join(' · ') || '—'}</td>
                            <td className="num font-bold">{F(r.total)}</td>
                            <td className="text-right">
                                <button type="button" className="text-xs font-bold text-navy" onClick={() => onEdit(r)}>
                                    Modifier
                                </button>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </Section>
    );
}

function RouteForm({ row, quarries, sites, feeTypes, onClose }) {
    const form = useForm({
        quarry_id: row?.quarry_id ?? quarries[0]?.id ?? '',
        site_id: row?.site_id ?? sites[0]?.id ?? '',
        fees: row?.fees?.length ? row.fees : feeTypes.map((f) => ({ label: f.label, amount: f.default_amount ?? 0 })),
    });
    const total = form.data.fees.reduce((a, f) => a + (Number(f.amount) || 0), 0);
    const submit = () => {
        const options = { preserveScroll: true, onSuccess: onClose };
        row ? form.patch(`/referentiels/routes/${row.id}`, options) : form.post('/referentiels/routes', options);
    };
    const setFee = (i, patch) => form.setData('fees', form.data.fees.map((f, j) => (j === i ? { ...f, ...patch } : f)));
    return (
        <Drawer
            open
            onClose={onClose}
            title={row ? 'Modifier le modèle de trajet' : 'Nouveau modèle de trajet'}
            footer={
                <>
                    <Button variant="secondary" onClick={onClose}>
                        Annuler
                    </Button>
                    <Button onClick={submit} disabled={form.processing}>
                        Enregistrer · {F(total)}
                    </Button>
                </>
            }
        >
            <Field label="Carrière" htmlFor="rt-q" error={form.errors.quarry_id}>
                <Select id="rt-q" value={form.data.quarry_id} onChange={(e) => form.setData('quarry_id', e.target.value)}>
                    {quarries.map((q) => (
                        <option key={q.id} value={q.id}>
                            {q.name}
                        </option>
                    ))}
                </Select>
            </Field>
            <Field label="Chantier" htmlFor="rt-s" error={form.errors.site_id}>
                <Select id="rt-s" value={form.data.site_id} onChange={(e) => form.setData('site_id', e.target.value)}>
                    {sites.map((s) => (
                        <option key={s.id} value={s.id}>
                            {s.name} · {s.client}
                        </option>
                    ))}
                </Select>
            </Field>
            <fieldset className="flex flex-col gap-2">
                <legend className="mb-1 text-[13px] font-semibold text-slate-600">Frais de route</legend>
                {form.data.fees.map((f, i) => (
                    <div key={i} className="grid grid-cols-[1fr_150px_36px] items-center gap-2">
                        <Input aria-label="Libellé" value={f.label} onChange={(e) => setFee(i, { label: e.target.value })} className="min-h-10" />
                        <MoneyInput aria-label={`Montant ${f.label}`} value={f.amount} onChange={(v) => setFee(i, { amount: v || 0 })} className="min-h-10" />
                        <button type="button" aria-label={`Retirer ${f.label}`} className="text-lg font-bold text-slate-400 hover:text-red-700" onClick={() => form.setData('fees', form.data.fees.filter((_, j) => j !== i))}>
                            ×
                        </button>
                    </div>
                ))}
                <button type="button" className="self-start text-xs font-bold text-navy" onClick={() => form.setData('fees', [...form.data.fees, { label: 'Autre frais', amount: 0 }])}>
                    + Ajouter un frais
                </button>
            </fieldset>
        </Drawer>
    );
}
