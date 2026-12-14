import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { Button, Field, Input, PageHeader, Pill, Section, Select, cx } from '@/Components/ui';

const TONE = { created: 'green', updated: 'blue', deleted: 'red', submitted: 'orange', validated: 'green', rejected: 'red', disbursed: 'blue', closed: 'green', reopened: 'orange', login: 'gray', logout: 'gray' };

function show(v) {
    if (v === null || v === undefined || v === '') return '—';
    if (typeof v === 'object') return JSON.stringify(v);
    return String(v);
}

export default function Audit({ logs, filters, users, actions }) {
    const [q, setQ] = useState(filters.q ?? '');
    const [open, setOpen] = useState(null);
    const apply = (patch) => router.get('/audit', { ...filters, ...patch }, { preserveState: true, preserveScroll: true, replace: true });

    return (
        <AppLayout title="Journal d'audit">
            <PageHeader title="Journal d'audit" subtitle="Toutes les créations, modifications, validations et réouvertures, avec les valeurs avant et après · non modifiable" />

            <Section title="Filtres">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        apply({ q: q || undefined, page: undefined });
                    }}
                    className="grid items-end gap-3"
                    style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))' }}
                >
                    <Field label="Utilisateur" htmlFor="a-u">
                        <Select id="a-u" value={filters.user ?? ''} onChange={(e) => apply({ user: e.target.value || undefined, page: undefined })}>
                            <option value="">Tous</option>
                            <option value="system">Système</option>
                            {users.map((u) => (
                                <option key={u.id} value={u.id}>
                                    {u.name}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Action" htmlFor="a-a">
                        <Select id="a-a" value={filters.action ?? ''} onChange={(e) => apply({ action: e.target.value || undefined, page: undefined })}>
                            <option value="">Toutes</option>
                            {Object.entries(actions).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Recherche" htmlFor="a-q">
                        <Input id="a-q" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Ex. : S50, 6690 MN 01, carburant" />
                    </Field>
                    <div className="flex gap-2">
                        <Button type="submit">Rechercher</Button>
                        {(filters.user || filters.action || filters.q) && (
                            <Button
                                variant="secondary"
                                onClick={() => {
                                    setQ('');
                                    router.get('/audit');
                                }}
                            >
                                Effacer
                            </Button>
                        )}
                    </div>
                </form>
            </Section>

            <Section title={`${logs.total} événement(s)`} bodyClassName="overflow-x-auto">
                <table className="t min-w-[960px]">
                    <thead>
                        <tr>
                            <th scope="col" style={{ width: '14%' }}>Date</th>
                            <th scope="col" style={{ width: '16%' }}>Utilisateur</th>
                            <th scope="col" style={{ width: '12%' }}>Action</th>
                            <th scope="col" style={{ width: '14%' }}>Objet</th>
                            <th scope="col" style={{ width: '36%' }}>Libellé</th>
                            <th scope="col" style={{ width: '8%' }}>
                                <br />
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {logs.data.length === 0 && (
                            <tr>
                                <td colSpan={6} className="py-6 text-center text-sm text-slate-600">
                                    Aucun événement.
                                </td>
                            </tr>
                        )}
                        {logs.data.map((l) => {
                            const hasDiff = (l.before && Object.keys(l.before).length) || (l.after && Object.keys(l.after).length);
                            const keys = [...new Set([...Object.keys(l.before ?? {}), ...Object.keys(l.after ?? {})])];
                            return [
                                <tr key={l.id}>
                                    <td className="text-[13px] tabular-nums">{l.when}</td>
                                    <td>{l.user}</td>
                                    <td>
                                        <Pill tone={TONE[l.action] ?? 'gray'}>{l.action_label}</Pill>
                                    </td>
                                    <td className="text-[13px] text-slate-600">{l.subject ?? '—'}</td>
                                    <td className="text-[13px]">{l.label}</td>
                                    <td className="text-right">
                                        {hasDiff ? (
                                            <button type="button" aria-expanded={open === l.id} className="text-xs font-bold text-navy" onClick={() => setOpen(open === l.id ? null : l.id)}>
                                                {open === l.id ? 'Masquer' : 'Détail'}
                                            </button>
                                        ) : null}
                                    </td>
                                </tr>,
                                open === l.id && (
                                    <tr key={`${l.id}-d`} className="bg-slate-50">
                                        <td colSpan={6} className="px-5 py-3">
                                            <table className="w-full text-[13px]">
                                                <thead>
                                                    <tr className="text-left text-xs text-slate-600">
                                                        <th scope="col" className="w-1/4 py-1">Champ</th>
                                                        <th scope="col" className="w-[37%] py-1">Avant</th>
                                                        <th scope="col" className="py-1">Après</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {keys.map((k) => (
                                                        <tr key={k} className="border-t border-slate-200">
                                                            <th scope="row" className="py-1.5 font-semibold">{k}</th>
                                                            <td className="break-all py-1.5 text-red-700">{show(l.before?.[k])}</td>
                                                            <td className="break-all py-1.5 text-green-700">{show(l.after?.[k])}</td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </td>
                                    </tr>
                                ),
                            ];
                        })}
                    </tbody>
                </table>
                {logs.last_page > 1 && (
                    <nav aria-label="Pagination" className="flex flex-wrap items-center justify-center gap-1 border-t border-slate-200 px-5 py-3">
                        {logs.links.map((link, i) => (
                            <Link
                                key={i}
                                href={link.url ?? '#'}
                                preserveScroll
                                aria-current={link.active ? 'page' : undefined}
                                className={cx('flex min-h-9 min-w-9 items-center justify-center rounded-lg px-2.5 text-sm', link.active ? 'bg-navy font-bold text-white' : link.url ? 'text-slate-700 hover:bg-slate-100' : 'pointer-events-none text-slate-300')}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ))}
                    </nav>
                )}
            </Section>
        </AppLayout>
    );
}
