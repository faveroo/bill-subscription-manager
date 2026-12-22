import { Head, router, usePage } from '@inertiajs/react';
import { Link } from '@/components/ui/Link';
import type { ReactNode } from 'react';
import { getSubscriptionIcon } from '@/icons/subscriptionIcons';
import type { SubscriptionInfoProps } from '@/types/pages/subscriptions';
import OccurrenceList, { centsLabel } from '@/components/billing/OccurrenceList';
import { commitmentLabels, deadlineFields } from '@/components/subscriptions/CommitmentMetadata';
import MainLayout from '../../layouts/MainLayout';

function formatCurrencyBRL(value: number | string) {
    return new Intl.NumberFormat('pt-BR', {
        style: 'currency',
        currency: 'BRL',
    }).format(Number(value));
}

function parseDateOnlyToUtcNoon(value?: string | Date | null) {
    if (!value) {
        return null;
    }

    if (value instanceof Date && !Number.isNaN(value.getTime())) {
        return new Date(
            Date.UTC(
                value.getFullYear(),
                value.getMonth(),
                value.getDate(),
                12,
                0,
                0,
            ),
        );
    }

    if (typeof value !== 'string') {
        return null;
    }

    const isoPrefix = value.match(/^(\d{4})-(\d{2})-(\d{2})/);

    if (!isoPrefix) {
        return null;
    }

    const year = Number(isoPrefix[1]);
    const month = Number(isoPrefix[2]);
    const day = Number(isoPrefix[3]);

    if (!year || !month || !day) {
        return null;
    }

    return new Date(Date.UTC(year, month - 1, day, 12, 0, 0));
}

export default function SubscriptionInfo() {
    const { props } = usePage<SubscriptionInfoProps>();
    const subscription = props.subscription;
    const lastBillingDate = parseDateOnlyToUtcNoon(subscription.first_due_date ?? subscription.last_billing);
    const formatted = lastBillingDate
        ? new Intl.DateTimeFormat('pt-BR', {
            weekday: 'short',
            day: '2-digit',
            month: 'long',
            year: 'numeric',
            timeZone: 'America/Sao_Paulo',
        }).format(lastBillingDate)
        : '';
    const nextBillingDate = parseDateOnlyToUtcNoon(subscription.next_billing_date);
    const formattedNextBilling = nextBillingDate
        ? new Intl.DateTimeFormat('pt-BR', {
            weekday: 'short',
            day: '2-digit',
            month: 'long',
            year: 'numeric',
            timeZone: 'America/Sao_Paulo',
        }).format(nextBillingDate)
        : '';

    const billingCycleName = subscription.billing_cycle?.name ?? '—';

    function handleToggleActive() {
        const nextActionLabel = subscription.is_active ? 'inativar' : 'ativar';

        if (
            !confirm(
                `Tem certeza que deseja ${nextActionLabel} este compromisso?`,
            )
        ) {
            return;
        }

        router.patch(`/subscriptions/${subscription.id}/toggle-active`);
    }

    return (
        <>
            <Head title={`Compromisso • ${subscription.name}`} />

            <div className="w-full mx-auto max-w-4xl space-y-4">
                <div className="flex items-center justify-between gap-3">
                    <div className="min-w-0">
                        <div className="flex items-center gap-3">
                            <Link
                                href="/subscriptions"
                                variant='secondary'
                                className="px-3 py-1 text-sm text-white transition-colors"
                            >
                                Voltar
                            </Link>
                        </div>

                        <div className="inline-flex items-center gap-5 mt-2">
                            <h1 className="mt-2 truncate text-3xl font-bold text-white">
                                {subscription.name}
                            </h1>
                            <div className="mt-2">
                                {subscription.category?.name ? (
                                    <span className="items-center rounded-full bg-zinc-800/20 px-2.5 py-1 text-xs text-zinc-200 ring-1 ring-white/10">
                                        {subscription.category.name}
                                    </span>
                                ) : null}
                            </div>
                        </div>
                    </div>

                    <div className="shrink-0 text-white/95">
                        {getSubscriptionIcon(subscription.name, {
                            size: 64,
                            title: subscription.name,
                        })}
                    </div>
                </div>

                <div className="grid md:grid-cols-6 gap-5 grid-cols-2">
                    <div className="rounded-xl md:col-span-2 col-span-1 border border-zinc-700 bg-zinc-800 p-4">
                        <p className="text-sm text-zinc-300">Valor estimado por ciclo</p>
                        <p className="mt-1 text-2xl font-semibold text-white">
                            {formatCurrencyBRL(subscription.price)}  <span className="text-zinc-400 text-xs">{subscription.billing_cycle?.name}</span>
                        </p>
                    </div>

                    <div className="rounded-xl md:col-span-2 col-span-1 border border-zinc-700 bg-zinc-800 p-4">
                        <p className="text-sm text-zinc-300">Pago (registro manual)</p>
                        <p className="mt-1 text-2xl font-semibold text-white">
                            {formatCurrencyBRL(subscription.total_paid)} <span className='text-zinc-400 text-xs'>Total</span>
                        </p>
                    </div>

                    <div className="rounded-xl col-span-2 border border-zinc-700 bg-zinc-800 p-4">
                        <p className="text-sm text-zinc-300">
                            Ciclo de cobrança
                        </p>
                        <p className="mt-1 text-xl font-semibold text-white">
                            {billingCycleName}
                        </p>
                    </div>
                    <div className="rounded-xl md:col-span-3 col-span-2 border border-zinc-700 bg-zinc-800 p-4">
                        <p className="text-sm text-zinc-300">{subscription.first_due_date ? "Primeiro vencimento previsto" : "Referência de cobrança"}</p>
                        <p className="mt-1 text-xl font-semibold text-white">
                            {formatted}
                        </p>
                    </div>

                    <div className="rounded-xl border md:col-span-3 col-span-2 border-zinc-700 bg-zinc-800 p-4">
                        <p className="text-sm text-zinc-300">
                            Próximo vencimento previsto
                        </p>
                        <p className="mt-1 text-2xl font-semibold text-white">
                            {subscription.import_reversed_at ? "Sem cobrança · revertido" : formattedNextBilling || "—"}
                        </p>
                    </div>
                </div>

                {subscription.import_reversed_at && <p className="ledger-panel p-4 text-sm text-amber-100">Importação revertida. O compromisso e o histórico estão preservados, sem edição ou reativação. Para cadastrar um novo compromisso, use o cadastro manual.</p>}
                <section className="ledger-panel space-y-4 p-5">
                    <div className="flex flex-wrap items-center justify-between gap-3"><div><h2 className="text-xl font-semibold">Prazos e condições</h2><p className="mt-1 text-sm text-zinc-400">{commitmentLabels[subscription.commitment_kind ?? (subscription.installment_count ? 'installment' : 'fixed')]}</p></div>{!subscription.import_reversed_at && <Link href={`/subscriptions/${subscription.id}/edit`} variant="secondary">Editar prazos</Link>}</div>
                    <dl className="grid gap-4 sm:grid-cols-3">{deadlineFields.map(([key, label]) => <div key={key} className="rounded-lg border border-white/10 p-3"><dt className="text-xs text-zinc-400">{label}</dt><dd className="mt-2 text-sm font-semibold">{subscription[key] ? subscription[key]?.slice(0, 10).split('-').reverse().join('/') : 'Não informado'}</dd></div>)}</dl>
                    <p className="text-xs text-zinc-400">Datas informadas por você. Nenhum cancelamento ou renovação é realizado pelo Vencilo.</p>
                </section>
                <section className="ledger-panel">
                    <div className="border-b border-white/10 p-5">
                        <h2 className="text-xl font-semibold">Cobranças e pagamentos</h2>
                        <p className="mt-1 text-sm text-zinc-400">Previsões e registros informados por você. Não há confirmação bancária automática.</p>
                    </div>
                    {subscription.installment_count && <p className="border-b border-white/10 px-5 py-3 text-sm text-zinc-400">Compromisso de {subscription.installment_count} parcela(s). As cobranças são registradas individualmente.</p>}
                    <OccurrenceList occurrences={props.occurrences ?? []} linkSubscription={false} />
                </section>
                {!!props.priceHistory?.length && <section className="ledger-panel">
                    <div className="border-b border-white/10 p-5"><h2 className="text-xl font-semibold">Histórico de valores previstos</h2><p className="mt-1 text-sm text-zinc-400">Valores de referência por ciclo; mudanças afetam somente vencimentos futuros não confirmados.</p></div>
                    <ul className="divide-y divide-white/10">{props.priceHistory.map((entry) => <li key={entry.id} className="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm"><span className="text-zinc-300">A partir da cobrança {entry.effective_index + 1}</span><span className="ledger-amount font-semibold">{centsLabel(entry.amount_cents)}</span></li>)}</ul>
                </section>}
                <div className="rounded-xl border border-zinc-700 bg-zinc-800 p-4">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="text-sm text-zinc-300">Ações</div>
                        <div className="flex flex-col gap-2 sm:flex-row sm:justify-end">
                            {!subscription.import_reversed_at && <Link href={`/subscriptions/${subscription.id}/edit/`} > Editar </Link>}

                            <Link href={`/subscriptions/${subscription.id}/history/`} > Histórico de cobranças </Link>

                            {!subscription.import_reversed_at && <button
                                type="button"
                                onClick={handleToggleActive}
                                className={`rounded border cursor-pointer px-4 py-2 text-sm text-white transition-colors ${subscription.is_active ? 'hover:bg-red-700 hover:border-red-700 border-zinc-600' : 'hover:bg-green-700 border-green-700'}`}
                            >
                                {subscription.is_active
                                    ? 'Inativar compromisso'
                                    : 'Ativar compromisso'}
                            </button>}
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

SubscriptionInfo.layout = (page: ReactNode) => <MainLayout>{page}</MainLayout>;
