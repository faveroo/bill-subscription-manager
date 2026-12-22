import { Head } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useEffect, useState } from 'react';
import MainLayout from '../../layouts/MainLayout';

type Settings = { enabled: boolean; timezone: string };
const endpoint = '/notifications/settings';
const timezones = ['America/Sao_Paulo', 'America/Manaus', 'America/Rio_Branco', 'America/Noronha', 'UTC', 'Europe/Lisbon'];

export default function Configuracoes() {
    const [settings, setSettings] = useState<Settings | null>(null);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');

    useEffect(() => {
        const controller = new AbortController();
        fetch(endpoint, { credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: controller.signal })
            .then((response) => {
                if (!response.ok) throw new Error();
                return response.json();
            })
            .then((value: Settings) => setSettings(value))
            .catch(() => { if (!controller.signal.aborted) setError('Não foi possível carregar a configuração. Recarregue a página e tente novamente.'); });
        return () => controller.abort();
    }, []);

    async function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!settings || saving) return;
        setSaving(true); setError(''); setNotice('');
        try {
            const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
            const response = await fetch(endpoint, {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify(settings),
            });
            if (!response.ok) throw new Error();
            const result = await response.json() as Settings;
            setSettings(result);
            setNotice('Preferências salvas.');
        } catch {
            setError('Não foi possível salvar. Verifique sua sessão e tente novamente.');
        } finally {
            setSaving(false);
        }
    }
    return (
        <>
            <Head title="Configurações" />
            <div className="mx-auto max-w-3xl space-y-5">
                <header><h1 className="text-3xl font-semibold text-white">Configurações</h1><p className="mt-2 text-sm text-zinc-400">Escolha se deseja receber lembretes dentro do Vencilo.</p></header>
                <section className="ledger-panel space-y-5 p-5 sm:p-7">
                    <div><h2 className="text-xl font-semibold">Lembretes de cobrança</h2><p className="mt-2 text-sm text-zinc-400">Os lembretes são opcionais e aparecem no sino de notificações. Não são envio de e-mail, nem confirmação de pagamento.</p></div>
                    {settings ? <form onSubmit={save} className="space-y-5">
                        <label className="flex min-h-11 items-center gap-3 text-sm font-medium"><input type="checkbox" className="size-5" checked={settings.enabled} onChange={(event) => setSettings({ ...settings, enabled: event.target.checked })} /> Ativar lembretes no aplicativo</label>
                        <div><label htmlFor="reminder-timezone" className="mb-2 block text-sm font-medium">Fuso horário</label><select id="reminder-timezone" className="h-11 w-full rounded-lg bg-zinc-800 px-3 ring-1 ring-white/10" value={settings.timezone} onChange={(event) => setSettings({ ...settings, timezone: event.target.value })}>
                            {[...new Set([...timezones, settings.timezone])].map((timezone) => <option key={timezone} value={timezone}>{timezone}</option>)}
                        </select></div>
                        <button className="ledger-primary" type="submit" disabled={saving}>{saving ? 'Salvando…' : 'Salvar preferências'}</button>
                    </form> : !error && <p className="text-sm text-zinc-400" role="status">Carregando preferências…</p>}
                    {error && <p className="text-sm text-rose-200" role="alert">{error}</p>}
                    {notice && <p className="text-sm text-emerald-200" role="status">{notice}</p>}
                </section>
            </div>
        </>
    );
}
Configuracoes.layout = (page: ReactNode) => <MainLayout>{page}</MainLayout>;
