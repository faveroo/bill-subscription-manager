import { Link, useForm } from '@inertiajs/react';
import { useId, useState } from 'react';
import type { BillingOccurrence } from '@/types/model/occurrence';
import { getSubscriptionIcon } from '@/icons/subscriptionIcons';

const money = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
export function centsLabel(cents: number) {
    return money.format(cents / 100);
}
function dateLabel(date: string) {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(date);
    return match ? `${match[3]}/${match[2]}/${match[1]}` : date;
}

function amountToCents(value: string): number | null {
    const normalized = value.trim().replace(',', '.');
    if (!/^\d{1,6}(?:\.\d{1,2})?$/.test(normalized)) return null;
    const [integer, fraction = ''] = normalized.split('.');
    return Number(integer) * 100 + Number(fraction.padEnd(2, '0'));
}

const statusLabels = {
    pending: 'Prevista',
    overdue: 'Vencida · não confirmada',
    paid: 'Pagamento registrado',
};

function OccurrenceRow({ occurrence, linkSubscription = true }: { occurrence: BillingOccurrence; linkSubscription?: boolean }) {
    const [confirming, setConfirming] = useState(false);
    const [amount, setAmount] = useState((occurrence.amount_cents / 100).toFixed(2).replace('.', ','));
    const [localError, setLocalError] = useState('');
    const inputId = useId();
    const form = useForm({ paid_amount_cents: occurrence.amount_cents });
    const paid = occurrence.status === 'paid';

    function register(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const cents = amountToCents(amount);
        if (cents === null) {
            setLocalError('Informe um valor válido com até duas casas decimais.');
            return;
        }
        setLocalError('');
        form.transform(() => ({ paid_amount_cents: cents }));
        form.post(`/occurrences/${occurrence.id}/pay`, {
            preserveScroll: true,
            onSuccess: () => setConfirming(false),
        });
    }

    return (
        <li className="min-w-0 px-4 py-4 sm:px-5">
            <div className="flex flex-wrap items-center gap-x-3 gap-y-3">
                <span className="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-zinc-800 text-zinc-200" aria-hidden="true">
                    {getSubscriptionIcon(occurrence.name, { size: 20 }) ?? <svg viewBox="0 0 24 24" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/></svg>}
                </span>
                <div className="min-w-0 flex-1">
                    {linkSubscription ? <Link href={`/subscriptions/${occurrence.subscription_id}`} className="block break-words text-sm font-semibold text-white hover:underline">{occurrence.name}</Link> : <p className="break-words text-sm font-semibold text-white">{occurrence.name}</p>}
                    <p className="mt-1 text-xs text-zinc-400">Vencimento: {dateLabel(occurrence.due_date)}</p>
                </div>
                <div className="shrink-0 text-right">
                    <p className="ledger-amount text-base font-semibold text-white">{centsLabel(paid ? (occurrence.paid_amount_cents ?? 0) : occurrence.amount_cents)}</p>
                    <p className={`mt-1 text-xs ${occurrence.status === 'overdue' ? 'text-rose-200' : paid ? 'text-emerald-200' : 'text-zinc-400'}`}>{statusLabels[occurrence.status]}</p>
                </div>
                {!paid && !confirming && <button type="button" className="ledger-secondary ml-auto w-full sm:w-auto" onClick={() => { setAmount((occurrence.amount_cents / 100).toFixed(2).replace('.', ',')); setLocalError(''); form.clearErrors(); setConfirming(true); }}>Registrar pagamento</button>}
            </div>
            {paid && occurrence.paid_at && <p className="mt-2 text-xs text-zinc-400">Confirmado manualmente em {new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short', timeZone: 'America/Sao_Paulo' }).format(new Date(occurrence.paid_at))}.</p>}
            {!paid && confirming && (
                <form className="mt-4 space-y-3 rounded-lg border border-emerald-500/20 bg-emerald-500/5 p-4" onSubmit={register}>
                    <p className="text-sm text-zinc-200">Registre apenas se você já realizou o pagamento. O Vencilo não consulta o banco nem efetua pagamentos.</p>
                    <div>
                        <label className="mb-1 block text-sm font-medium" htmlFor={inputId}>Valor pago (R$)</label>
                        <input id={inputId} className="h-11 w-full max-w-xs rounded-lg bg-zinc-800 px-3 ring-1 ring-white/10" inputMode="decimal" value={amount} aria-invalid={!!(localError || form.errors.paid_amount_cents)} onChange={(event) => setAmount(event.target.value)} disabled={form.processing} autoFocus />
                    </div>
                    {(localError || form.errors.paid_amount_cents) && <p className="text-sm text-rose-200" role="alert">{localError || form.errors.paid_amount_cents}</p>}
                    <div className="flex flex-wrap gap-2">
                        <button type="submit" className="ledger-primary" disabled={form.processing}>{form.processing ? 'Registrando…' : 'Confirmar pagamento'}</button>
                        <button type="button" className="ledger-secondary" disabled={form.processing} onClick={() => { setConfirming(false); setLocalError(''); form.clearErrors(); }}>Cancelar</button>
                    </div>
                </form>
            )}
        </li>
    );
}

export default function OccurrenceList({ occurrences, linkSubscription = true }: { occurrences: BillingOccurrence[]; linkSubscription?: boolean }) {
    const ordered = [...occurrences].sort((a, b) => a.due_date.localeCompare(b.due_date));
    return ordered.length ? (
        <ul className="divide-y divide-white/10">
            {ordered.map((item) => <OccurrenceRow key={item.id} occurrence={item} linkSubscription={linkSubscription} />)}
        </ul>
    ) : <p className="p-5 text-sm text-zinc-400">Nenhuma cobrança nesta situação.</p>;
}
