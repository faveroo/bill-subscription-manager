import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { getSubscriptionIcon } from '@/icons/subscriptionIcons';
import { cn } from '@/lib/utils';
import type { EditSubscriptionPageProps } from '@/types/pages/subscriptions';
import CommitmentMetadata, { defaultMetadata } from '@/components/subscriptions/CommitmentMetadata';
import MainLayout from '../../layouts/MainLayout';

export default function EditSubscription({
    subscription,
    categories,
    billingCycles,
}: EditSubscriptionPageProps) {
    function pad2(value: number) {
        return String(value).padStart(2, '0');
    }

    function toDateInputValue(value?: string | Date) {
        if (!value) {
            return '';
        }

        if (value instanceof Date && !Number.isNaN(value.getTime())) {
            return `${value.getFullYear()}-${pad2(value.getMonth() + 1)}-${pad2(value.getDate())}`;
        }

        if (typeof value === 'string') {
            if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
                return value;
            }

            const isoPrefix = value.match(/^(\d{4}-\d{2}-\d{2})/);

            if (isoPrefix) {
                return isoPrefix[1];
            }

            const br = value.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);

            if (br) {
                return `${br[3]}-${br[2]}-${br[1]}`;
            }

            const parsed = new Date(value);

            if (!Number.isNaN(parsed.getTime())) {
                return `${parsed.getUTCFullYear()}-${pad2(parsed.getUTCMonth() + 1)}-${pad2(parsed.getUTCDate())}`;
            }
        }

        return '';
    }

    const { data, setData, put, processing, errors, transform } = useForm({
        name: subscription.name ?? '',
        price: String(subscription.price ?? ''),
        category_id: String(subscription.category?.id ?? ''),
        billing_cycle_id: String(subscription.billing_cycle?.id ?? ''),
        last_billing: toDateInputValue(subscription.last_billing),
        service_url: String(subscription.service_url ?? ''),
        login_identifier: String(subscription.login_identifier ?? ''),
        notes: String(subscription.notes ?? ''),
        ...defaultMetadata,
        commitment_kind: subscription.commitment_kind ?? (subscription.installment_count ? 'installment' : 'fixed'),
        installment_count: String(subscription.installment_count ?? ''),
        trial_ends_on: subscription.trial_ends_on ?? '',
        renewal_review_on: subscription.renewal_review_on ?? '',
        cancellation_deadline_on: subscription.cancellation_deadline_on ?? '',
    });

    const fieldBase =
        'h-11 w-full rounded-xl bg-zinc-800 px-3 text-white ring-1 ring-white/10 placeholder:text-zinc-400 transition focus:bg-zinc-800 focus:ring-2 focus:ring-white/15 focus:outline-none';
    const fieldError =
        'ring-2 ring-rose-500/40 ring-offset-0 focus:ring-2 focus:ring-rose-500/40';

    const fieldClass = (hasError: boolean) =>
        cn(fieldBase, hasError ? fieldError : null);

    function handleSubmit(e: React.SubmitEvent) {
        e.preventDefault();
        transform((value) => ({ ...value, category_id: value.category_id || null, installment_count: value.commitment_kind === 'installment' ? value.installment_count || null : null, trial_ends_on: value.trial_ends_on || null, renewal_review_on: value.renewal_review_on || null, cancellation_deadline_on: value.cancellation_deadline_on || null }));
        put(`/subscriptions/${subscription.id}`);
    }

    return (
        <>
            <Head title={`Editar • ${subscription.name}`} />

            <div className="mx-auto w-full max-w-2xl space-y-4 text-zinc-100">
                <div className="flex items-start justify-between gap-4">
                    <div className="min-w-0">
                        <Link
                            href={`/subscriptions/${subscription.id}`}
                            className="inline-flex items-center rounded-xl bg-white/5 px-3 py-1 text-sm text-white ring-1 ring-white/10 transition-colors hover:bg-white/10"
                        >
                            Voltar
                        </Link>
                        <h1 className="mt-3 truncate text-2xl font-semibold tracking-tight text-white">
                            Editar compromisso
                        </h1>
                        <p className="mt-1 text-sm text-zinc-400">
                            Atualize os dados do compromisso e salve as
                            alterações.
                        </p>
                    </div>

                    <div className="shrink-0">
                        <div className="rounded-xl bg-white/5 p-3 text-zinc-200 ring-1 ring-white/10">
                            {getSubscriptionIcon(data.name, {
                                size: 26,
                                title: data.name || 'Compromisso',
                            })}
                        </div>
                    </div>
                </div>

                <div className="rounded-xl border border-white/10 bg-zinc-900/35 p-6 shadow-sm shadow-black/30 ring-1 ring-white/5">
                    <form onSubmit={handleSubmit} className="space-y-5">
                        <p className="rounded-lg border border-white/10 bg-zinc-800 p-3 text-sm text-zinc-300">Alterações de preço valem somente para cobranças futuras ainda não confirmadas. Vencimentos de hoje, anteriores e pagamentos registrados não são alterados. Quando já existem cobranças, o ciclo e a data de referência não podem mudar.</p>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="sm:col-span-2">
                                <label htmlFor="edit-name" className="mb-1 block text-sm font-medium text-white">
                                    Nome
                                </label>
                                <input id="edit-name" aria-invalid={!!errors.name}
                                    type="text"
                                    value={data.name}
                                    onChange={(e) =>
                                        setData('name', e.target.value)
                                    }
                                    className={fieldClass(!!errors.name)}
                                />
                                {errors.name ? (
                                    <p className="mt-1 text-sm text-rose-200">
                                        {errors.name}
                                    </p>
                                ) : null}
                            </div>

                            <div>
                                <label htmlFor="edit-price" className="mb-1 block text-sm font-medium text-white">
                                    Preço (R$)
                                </label>
                                <input id="edit-price" aria-invalid={!!errors.price}
                                    type="number"
                                    inputMode="decimal"
                                    step="0.01"
                                    value={data.price}
                                    onChange={(e) =>
                                        setData('price', e.target.value)
                                    }
                                    className={fieldClass(!!errors.price)}
                                />
                                {errors.price ? (
                                    <p className="mt-1 text-sm text-rose-200">
                                        {errors.price}
                                    </p>
                                ) : null}
                            </div>

                            <div>
                                <label htmlFor="edit-category_id" className="mb-1 block text-sm font-medium text-white">
                                    Categoria
                                </label>
                                <select id="edit-category_id" aria-invalid={!!errors.category_id}
                                    value={data.category_id}
                                    onChange={(e) =>
                                        setData('category_id', e.target.value)
                                    }
                                    className={cn(
                                        fieldClass(!!errors.category_id),
                                        'appearance-none',
                                    )}
                                >
                                    <option
                                        value=""
                                        className="bg-zinc-900 text-white"
                                    >
                                        Selecione
                                    </option>
                                    {categories.map((cat) => (
                                        <option
                                            key={cat.id}
                                            value={cat.id}
                                            className="bg-zinc-900 text-white"
                                        >
                                            {cat.name}
                                        </option>
                                    ))}
                                </select>
                                {errors.category_id ? (
                                    <p className="mt-1 text-sm text-rose-200">
                                        {errors.category_id}
                                    </p>
                                ) : null}
                            </div>

                            <div>
                                <label htmlFor="edit-billing_cycle_id" className="mb-1 block text-sm font-medium text-white">
                                    Ciclo de cobrança
                                </label>
                                <select id="edit-billing_cycle_id" aria-invalid={!!errors.billing_cycle_id}
                                    value={data.billing_cycle_id}
                                    onChange={(e) =>
                                        setData(
                                            'billing_cycle_id',
                                            e.target.value,
                                        )
                                    }
                                    className={cn(
                                        fieldClass(!!errors.billing_cycle_id),
                                        'appearance-none',
                                    )}
                                >
                                    <option
                                        value=""
                                        className="bg-zinc-900 text-white"
                                    >
                                        Selecione
                                    </option>
                                    {billingCycles.map((cycle) => (
                                        <option
                                            key={cycle.id}
                                            value={cycle.id}
                                            className="bg-zinc-900 text-white"
                                        >
                                            {cycle.name}
                                        </option>
                                    ))}
                                </select>
                                {errors.billing_cycle_id ? (
                                    <p className="mt-1 text-sm text-rose-200">
                                        {errors.billing_cycle_id}
                                    </p>
                                ) : null}
                            </div>

                            <div>
                                <label htmlFor="edit-last_billing" className="mb-1 block text-sm font-medium text-white">
                                    Data de referência
                                </label>
                                <input id="edit-last_billing" aria-invalid={!!errors.last_billing}
                                    type="date"
                                    value={data.last_billing}
                                    onChange={(e) =>
                                        setData('last_billing', e.target.value)
                                    }
                                    className={fieldClass(!!errors.last_billing)}
                                />
                                {errors.last_billing ? (
                                    <p className="mt-1 text-sm text-rose-200">
                                        {errors.last_billing}
                                    </p>
                                ) : null}
                            </div>
                        </div>

                        <div className="border-t border-white/10 pt-5"><CommitmentMetadata prefix="edit" value={data} errors={errors} onChange={(values) => setData((previous) => ({ ...previous, ...values }))} /></div>
                        <div className="flex flex-col gap-2 border-t border-white/10 pt-4 sm:flex-row sm:justify-end">
                            <Link
                                href={`/subscriptions/${subscription.id}`}
                                className="inline-flex w-full items-center justify-center rounded-xl bg-white/5 px-4 py-2 text-sm font-medium text-white ring-1 ring-white/10 transition-colors hover:bg-white/10 sm:w-auto"
                            >
                                Cancelar
                            </Link>

                            <button
                                type="submit"
                                disabled={processing}
                                className="inline-flex w-full items-center justify-center rounded-xl bg-sky-500/20 px-4 py-2 text-sm font-medium text-sky-100 ring-1 ring-sky-500/25 transition-colors hover:bg-sky-500/25 disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto"
                            >
                                {processing ? 'Salvando…' : 'Salvar alterações'}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </>
    );
}

EditSubscription.layout = (page: ReactNode) => <MainLayout>{page}</MainLayout>;
