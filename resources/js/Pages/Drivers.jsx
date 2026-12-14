import { useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { Button, Drawer, Empty, Field, Input, MoneyInput, PageHeader, Pill, Section, Select, Tile, Tiles, cx } from '@/Components/ui';
import { F, signedF } from '@/lib/format';

const PAY = { recette: 'Versement de recette', salaire: 'Salaire fixe', appro: 'Approvisionnement' };

export default function Drivers({ week, drivers, modes }) {
    const [openId, setOpenId] = useState(null);
    const open = drivers.find((d) => d.id === openId);
    const withBalance = drivers.filter((d) => d.balance !== null);
    const debt = withBalance.filter((d) => d.balance < 0).reduce((a, d) => a + d.balance, 0);
    const soon = drivers.filter((d) => d.license_soon);

    return (
        <AppLayout title="Chauffeurs">
            <PageHeader title={`Chauffeurs${week ? ` · ${week.code}` : ''}`} subtitle="Versements, soldes de la semaine et forfaits d'approvisionnement" />
            {drivers.length === 0 ? (
                <Empty title="Aucun chauffeur actif" />
            ) : (
                <>
                    <Tiles>
                        <Tile label="Chauffeurs actifs" value={drivers.length} sub={`${drivers.filter((d) => d.vehicle).length} affectés à un camion`} />
                        <Tile label="Total reçu" value={F(withBalance.reduce((a, d) => a + d.received, 0))} sub="Recettes + versements complémentaires" />
                        <Tile label="Soldes négatifs" value={F(Math.abs(debt))} valueClass={debt < 0 ? 'text-red-700' : 'text-green-700'} sub={`${withBalance.filter((d) => d.balance < 0).length} chauffeur(s) en dessous de l'objectif`} />
                        <Tile label="Permis à renouveler" value={soon.length} valueClass={soon.length ? 'text-orange-700' : undefined} sub="Dans les 15 jours" />
                    </Tiles>
                    <Section title="Liste des chauffeurs" bodyClassName="overflow-x-auto">
                        <table className="t min-w-[900px]">
                            <thead>
                                <tr>
                                    <th scope="col" style={{ width: '22%' }}>Chauffeur</th>
                                    <th scope="col" style={{ width: '16%' }}>Camion · mode</th>
                                    <th scope="col" className="num" style={{ width: '14%' }}>Objectif ajusté</th>
                                    <th scope="col" className="num" style={{ width: '14%' }}>Reçu</th>
                                    <th scope="col" className="num" style={{ width: '14%' }}>Solde</th>
                                    <th scope="col" className="num" style={{ width: '12%' }}>Forfaits</th>
                                    <th scope="col" style={{ width: '8%' }}>
                                        <br />
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {drivers.map((d) => (
                                    <tr key={d.id}>
                                        <th scope="row" className="font-normal">
                                            <div className="flex flex-col">
                                                <span className="font-bold">{d.name}</span>
                                                <span className={cx('text-xs', d.license_soon ? 'font-semibold text-orange-700' : 'text-slate-600')}>
                                                    {d.phone ?? '—'}
                                                    {d.license_soon && ` · permis expire le ${d.license_expires_on}`}
                                                </span>
                                            </div>
                                        </th>
                                        <td>
                                            <div className="flex flex-col">
                                                <span className="font-semibold">{d.vehicle ?? '—'}</span>
                                                <span className="text-xs text-slate-600">{PAY[d.pay_mode] ?? d.pay_mode}</span>
                                            </div>
                                        </td>
                                        <td className="num">{d.expected === null ? '—' : F(d.expected)}</td>
                                        <td className="num font-bold">{d.received === null ? '—' : F(d.received)}</td>
                                        <td className={cx('num font-extrabold', d.balance === null ? '' : d.balance < 0 ? 'text-red-700' : 'text-green-700')}>{d.balance === null ? '—' : signedF(d.balance)}</td>
                                        <td className="num">{d.allowances ? F(d.allowances) : '—'}</td>
                                        <td className="text-right">
                                            <Button size="sm" variant="soft" onClick={() => setOpenId(d.id)}>
                                                Détail
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </Section>
                </>
            )}
            <DriverDrawer driver={open} week={week} modes={modes} onClose={() => setOpenId(null)} />
        </AppLayout>
    );
}

const DAY_TONE = { T: 'bg-green-50 text-green-800', D: 'bg-sky-50 text-sky-800', P: 'bg-red-50 text-red-800', A: 'bg-orange-50 text-orange-800', F: 'bg-slate-100 text-slate-600' };

function DriverDrawer({ driver, week, modes, onClose }) {
    const { today } = usePage().props;
    const form = useForm({ amount: '', mode: modes[0], date: today, note: '' });
    if (!driver) return null;
    const submit = (e) => {
        e.preventDefault();
        form.post(`/chauffeurs/${driver.id}/versements?week=${week.id}`, { preserveScroll: true, onSuccess: () => form.reset('amount', 'note') });
    };
    return (
        <Drawer open onClose={onClose} title={driver.name} subtitle={`${driver.vehicle ?? 'Sans camion'} · ${PAY[driver.pay_mode] ?? driver.pay_mode} · permis ${driver.license_no ?? '—'}${driver.license_expires_on ? ` (exp. ${driver.license_expires_on})` : ''}`}>
            {driver.balance !== null && (
                <div className="grid grid-cols-3 gap-2 text-center text-sm">
                    <div className="rounded-xl bg-slate-50 p-3">
                        <div className="text-xs text-slate-600">Objectif ajusté</div>
                        <strong>{F(driver.expected)}</strong>
                    </div>
                    <div className="rounded-xl bg-slate-50 p-3">
                        <div className="text-xs text-slate-600">Reçu</div>
                        <strong>{F(driver.received)}</strong>
                    </div>
                    <div className="rounded-xl bg-slate-50 p-3">
                        <div className="text-xs text-slate-600">Solde</div>
                        <strong className={driver.balance < 0 ? 'text-red-700' : 'text-green-700'}>{signedF(driver.balance)}</strong>
                    </div>
                </div>
            )}
            {driver.days.length > 0 && (
                <div>
                    <h3 className="mb-2 text-sm font-bold">Semaine jour par jour</h3>
                    <div className="grid grid-cols-6 gap-1.5">
                        {driver.days.map((d) => (
                            <div key={d.date} className={cx('flex min-h-16 flex-col items-center justify-center rounded-xl border border-slate-200 text-xs', d.status ? DAY_TONE[d.status] : 'bg-white text-slate-400')}>
                                <span className="font-semibold">{d.label}</span>
                                <strong className="text-sm">{d.status ?? (d.future ? '·' : '—')}</strong>
                                {d.trips > 0 && <span>{d.trips} course(s)</span>}
                            </div>
                        ))}
                    </div>
                </div>
            )}
            <div>
                <h3 className="mb-2 text-sm font-bold">Versements complémentaires</h3>
                {driver.payments.length === 0 && <p className="text-sm text-slate-600">Aucun versement complémentaire cette semaine.</p>}
                {driver.payments.map((p, i) => (
                    <div key={i} className="flex justify-between border-b border-slate-100 py-2 text-sm last:border-0">
                        <span>
                            {p.date} · {p.mode}
                            {p.note && ` · ${p.note}`}
                        </span>
                        <strong>{F(p.amount)}</strong>
                    </div>
                ))}
            </div>
            {week && (
                <form onSubmit={submit} className="flex flex-col gap-3 rounded-xl border border-slate-200 p-4">
                    <h3 className="text-sm font-bold">Enregistrer un versement (rattrapage de solde)</h3>
                    <div className="grid grid-cols-2 gap-3">
                        <Field label="Montant" htmlFor="dp-a" error={form.errors.amount}>
                            <MoneyInput id="dp-a" value={form.data.amount} onChange={(v) => form.setData('amount', v)} />
                        </Field>
                        <Field label="Mode" htmlFor="dp-m">
                            <Select id="dp-m" value={form.data.mode} onChange={(e) => form.setData('mode', e.target.value)}>
                                {modes.map((m) => (
                                    <option key={m}>{m}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Date" htmlFor="dp-d" error={form.errors.date}>
                            <Input id="dp-d" type="date" value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} />
                        </Field>
                        <Field label="Note" htmlFor="dp-n">
                            <Input id="dp-n" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                        </Field>
                    </div>
                    <Button type="submit" disabled={form.processing}>
                        Enregistrer le versement
                    </Button>
                </form>
            )}
            {!week && <Pill tone="gray">Aucune semaine sélectionnée</Pill>}
        </Drawer>
    );
}
