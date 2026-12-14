import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { Alert, Button, Drawer, Field, Input, MoneyInput, PageHeader, Pill, Section, Segmented, Select } from '@/Components/ui';
import { dateFr, fmt } from '@/lib/format';

export default function Settings({ tab: initialTab, groups, history, holidays, users, roles, modules, nextMonday }) {
    const [tab, setTab] = useState(['rules', 'holidays', 'users'].includes(initialTab) ? initialTab : 'rules');
    const change = (t) => {
        setTab(t);
        window.history.replaceState(window.history.state, '', `/parametres?tab=${t}`);
    };
    return (
        <AppLayout title="Paramètres">
            <PageHeader title="Paramètres" subtitle="Règles de calcul, jours fériés et comptes utilisateurs · réservé au Directeur Général" />
            <Segmented
                label="Rubrique"
                value={tab}
                onChange={change}
                options={[
                    { value: 'rules', label: 'Règles de gestion' },
                    { value: 'holidays', label: 'Jours fériés' },
                    { value: 'users', label: 'Utilisateurs' },
                ]}
            />
            {tab === 'rules' && <Rules groups={groups} history={history} nextMonday={nextMonday} />}
            {tab === 'holidays' && <Holidays holidays={holidays} />}
            {tab === 'users' && <Users users={users} roles={roles} modules={modules} />}
        </AppLayout>
    );
}

function Rules({ groups, history, nextMonday }) {
    const values = {};
    groups.forEach((g) => g.items.forEach((i) => (values[i.key] = i.value)));
    const form = useForm({ effective_from: nextMonday, values });
    const changed = Object.keys(values).filter((k) => Number(form.data.values[k]) !== Number(values[k])).length;
    const set = (key, v) => form.setData('values', { ...form.data.values, [key]: v });

    return (
        <>
            <Alert tone="blue" title="Les modifications ne sont pas rétroactives">
                Chaque valeur prend effet à la date choisie. Les semaines déjà saisies gardent les règles en vigueur à leur date.
            </Alert>
            {groups.map((g) => (
                <Section key={g.title} title={g.title} bodyClassName="grid gap-4 p-5" >
                    <div className="grid gap-4" style={{ gridTemplateColumns: 'repeat(auto-fill, minmax(260px, 1fr))' }}>
                        {g.items.map((i) => (
                            <Field key={i.key} label={`${i.label}${i.unit && i.unit !== 'F' ? ` (${i.unit})` : ''}`} htmlFor={`s-${i.key}`} help={i.help || undefined} error={form.errors[`values.${i.key}`]}>
                                {i.unit === 'F' ? (
                                    <MoneyInput id={`s-${i.key}`} value={form.data.values[i.key]} onChange={(v) => set(i.key, v ?? 0)} />
                                ) : (
                                    <Input id={`s-${i.key}`} type="number" min={0} step={i.unit === '×' ? 0.1 : 1} value={form.data.values[i.key]} onChange={(e) => set(i.key, e.target.value)} />
                                )}
                            </Field>
                        ))}
                    </div>
                </Section>
            ))}
            <div className="sticky bottom-3 z-10 flex flex-wrap items-end justify-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-lg">
                <Field label="Date d'effet" htmlFor="s-eff" error={form.errors.effective_from}>
                    <Input id="s-eff" type="date" value={form.data.effective_from} onChange={(e) => form.setData('effective_from', e.target.value)} />
                </Field>
                <Button disabled={!changed || form.processing} onClick={() => form.post('/parametres', { preserveScroll: true })}>
                    Enregistrer {changed ? `${changed} modification(s)` : ''}
                </Button>
            </div>
            <Section title="Historique des modifications" bodyClassName="overflow-x-auto">
                {history.length === 0 ? (
                    <p className="p-5 text-sm text-slate-600">Valeurs par défaut, aucune modification.</p>
                ) : (
                    <table className="t min-w-[700px]">
                        <thead>
                            <tr>
                                <th scope="col">Paramètre</th>
                                <th scope="col" className="num">Valeur</th>
                                <th scope="col">Date d'effet</th>
                                <th scope="col">Par</th>
                                <th scope="col">Le</th>
                            </tr>
                        </thead>
                        <tbody>
                            {history.map((h, i) => (
                                <tr key={i}>
                                    <th scope="row">{h.label}</th>
                                    <td className="num font-bold">{fmt(Number(h.value))}</td>
                                    <td>{h.effective_from}</td>
                                    <td>{h.author ?? '—'}</td>
                                    <td>{h.created_at}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </Section>
        </>
    );
}

function Holidays({ holidays }) {
    const form = useForm({ date: '', label: '' });
    const submit = (e) => {
        e.preventDefault();
        form.post('/jours-feries', { preserveScroll: true, onSuccess: () => form.reset() });
    };
    return (
        <div className="flex flex-wrap items-start gap-5">
            <Section title="Jours fériés" subtitle="Statut F suggéré automatiquement dans la grille des recettes" className="min-w-0 flex-[999_1_480px]" bodyClassName="px-5 py-1">
                {holidays.length === 0 && <p className="py-4 text-sm text-slate-600">Aucun jour férié.</p>}
                {holidays.map((h) => (
                    <div key={h.id} className="flex items-center justify-between gap-2 border-b border-slate-100 py-2.5 text-sm last:border-0">
                        <span>
                            <strong>{dateFr(h.date)}</strong> · {h.weekday} · {h.label}
                        </span>
                        <button type="button" className="text-xs font-bold text-red-700" onClick={() => router.delete(`/jours-feries/${h.id}`, { preserveScroll: true })}>
                            Retirer
                        </button>
                    </div>
                ))}
            </Section>
            <Section title="Ajouter un jour férié" className="min-w-0 flex-[1_1_300px]">
                <form onSubmit={submit} className="flex flex-col gap-3">
                    <Field label="Date" htmlFor="h-d" error={form.errors.date}>
                        <Input id="h-d" type="date" value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} />
                    </Field>
                    <Field label="Libellé" htmlFor="h-l" error={form.errors.label}>
                        <Input id="h-l" value={form.data.label} onChange={(e) => form.setData('label', e.target.value)} placeholder="Ex. : Fête de l'Indépendance" />
                    </Field>
                    <Button type="submit" disabled={form.processing}>
                        Ajouter
                    </Button>
                </form>
            </Section>
        </div>
    );
}

function Users({ users, roles, modules }) {
    const { auth } = usePage().props;
    const [editing, setEditing] = useState(null);
    return (
        <>
            <Section title="Comptes utilisateurs" actions={<Button size="sm" onClick={() => setEditing({})}>+ Nouveau compte</Button>} bodyClassName="overflow-x-auto">
                <table className="t min-w-[860px]">
                    <thead>
                        <tr>
                            <th scope="col" style={{ width: '22%' }}>Nom</th>
                            <th scope="col" style={{ width: '22%' }}>E-mail</th>
                            <th scope="col" style={{ width: '16%' }}>Profil</th>
                            <th scope="col" style={{ width: '26%' }}>Modules</th>
                            <th scope="col" style={{ width: '14%' }}>
                                <br />
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {users.map((u) => (
                            <tr key={u.id} className={u.is_active ? undefined : 'opacity-55'}>
                                <th scope="row">
                                    {u.name}
                                    {u.id === auth.user.id && <span className="font-normal text-slate-500"> · vous</span>}
                                </th>
                                <td>{u.email}</td>
                                <td>
                                    <Pill tone={u.role === 'dg' ? 'orange' : 'blue'}>{u.role_label}</Pill>
                                </td>
                                <td className="text-[13px] text-slate-600">{u.modules ? u.modules.map((m) => modules[m]).join(', ') : 'Tous les modules du profil'}</td>
                                <td className="text-right">
                                    <div className="flex justify-end gap-3 text-xs font-bold">
                                        <button type="button" className="text-navy" onClick={() => setEditing(u)}>
                                            Modifier
                                        </button>
                                        {u.id !== auth.user.id && (
                                            <button type="button" className={u.is_active ? 'text-red-700' : 'text-green-700'} onClick={() => router.patch(`/utilisateurs/${u.id}`, { is_active: !u.is_active }, { preserveScroll: true })}>
                                                {u.is_active ? 'Désactiver' : 'Réactiver'}
                                            </button>
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Section>
            {editing && <UserForm key={editing.id ?? 'new'} user={editing.id ? editing : null} roles={roles} modules={modules} onClose={() => setEditing(null)} />}
        </>
    );
}

function UserForm({ user, roles, modules, onClose }) {
    const form = useForm({ name: user?.name ?? '', email: user?.email ?? '', role: user?.role ?? 'om', restrict: !!user?.modules, modules: user?.modules ?? [], password: '' });
    const submit = () => {
        const options = { preserveScroll: true, onSuccess: onClose };
        form.transform((d) => {
            const out = { role: d.role, modules: d.restrict ? d.modules : null };
            if (d.password) out.password = d.password;
            if (!user) Object.assign(out, { name: d.name, email: d.email });
            return out;
        });
        user ? form.patch(`/utilisateurs/${user.id}`, options) : form.post('/utilisateurs', options);
    };
    const toggle = (m) => form.setData('modules', form.data.modules.includes(m) ? form.data.modules.filter((x) => x !== m) : [...form.data.modules, m]);

    return (
        <Drawer
            open
            onClose={onClose}
            title={user ? `Modifier · ${user.name}` : 'Nouveau compte'}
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
            {!user && (
                <>
                    <Field label="Nom complet" htmlFor="u-n" error={form.errors.name}>
                        <Input id="u-n" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    </Field>
                    <Field label="E-mail" htmlFor="u-e" error={form.errors.email}>
                        <Input id="u-e" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                    </Field>
                </>
            )}
            <Field label="Profil" htmlFor="u-r" error={form.errors.role}>
                <Select id="u-r" value={form.data.role} onChange={(e) => form.setData('role', e.target.value)}>
                    {Object.entries(roles).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </Select>
            </Field>
            <label className="flex items-center gap-2 text-sm font-semibold">
                <input type="checkbox" checked={form.data.restrict} onChange={(e) => form.setData('restrict', e.target.checked)} className="size-4" />
                Restreindre l'accès à certains modules (utilisateur autorisé)
            </label>
            {form.data.restrict && (
                <fieldset className="grid grid-cols-2 gap-2 rounded-xl border border-slate-200 p-3">
                    <legend className="px-1 text-xs font-semibold text-slate-600">Modules accessibles</legend>
                    {Object.entries(modules).map(([k, v]) => (
                        <label key={k} className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={form.data.modules.includes(k)} onChange={() => toggle(k)} className="size-4" />
                            {v}
                        </label>
                    ))}
                </fieldset>
            )}
            <Field label={user ? 'Nouveau mot de passe (laisser vide pour ne pas changer)' : 'Mot de passe (8 caractères minimum)'} htmlFor="u-p" error={form.errors.password}>
                <Input id="u-p" type="password" autoComplete="new-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
            </Field>
        </Drawer>
    );
}
