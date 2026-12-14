import { Head, useForm, usePage } from '@inertiajs/react';
import { Button, Field, Input } from '@/Components/ui';

export default function Login() {
    const { flash } = usePage().props;
    const form = useForm({ email: '', password: '', remember: false });
    const submit = (e) => {
        e.preventDefault();
        form.post('/connexion', { onFinish: () => form.reset('password') });
    };

    return (
        <div className="flex min-h-screen items-center justify-center bg-ground p-5 font-sans">
            <Head title="Connexion" />
            <form onSubmit={submit} className="flex w-full max-w-sm flex-col gap-5 rounded-2xl border border-slate-200 bg-white p-8">
                <img src="/images/logo-ouego.png" alt="OUEGO" className="w-36" />
                <div className="flex flex-col gap-1">
                    <h1 className="text-xl font-extrabold text-navy-dark">Gestion hebdomadaire</h1>
                    <p className="text-sm text-slate-600">Connectez-vous avec votre compte nominatif.</p>
                </div>
                {flash.error && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm font-semibold text-red-800">{flash.error}</p>}
                <Field label="Adresse e-mail" htmlFor="email" error={form.errors.email}>
                    <Input id="email" type="email" autoComplete="username" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} required autoFocus />
                </Field>
                <Field label="Mot de passe" htmlFor="password" error={form.errors.password}>
                    <Input id="password" type="password" autoComplete="current-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} required />
                </Field>
                <label className="flex min-h-11 items-center gap-2.5 text-sm">
                    <input type="checkbox" className="size-5" checked={form.data.remember} onChange={(e) => form.setData('remember', e.target.checked)} />
                    Rester connecté sur cet appareil
                </label>
                <Button type="submit" disabled={form.processing}>
                    Se connecter
                </Button>
            </form>
        </div>
    );
}
