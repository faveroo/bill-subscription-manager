import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import type { NewSubscriptionPageProps } from '@/types/pages/subscriptions';
import CommitmentMetadata, { defaultMetadata } from '@/components/subscriptions/CommitmentMetadata';
import MainLayout from '../../layouts/MainLayout';
import FormFieldError from '@/components/ui/FormFieldError';

const field = 'h-11 w-full rounded-lg bg-zinc-800 px-3 text-white ring-1 ring-white/10 placeholder:text-zinc-400 focus:ring-2 focus:ring-emerald-500/40';
const label = 'mb-2 block text-sm font-medium text-white';

export default function NewSubscription({ billingCycles, categories, ledgerToday }: NewSubscriptionPageProps) {
    const form = useForm({
        name: '',
        price: '',
        first_due_date: ledgerToday,
        billing_cycle_id: '',
        category_id: '',
        service_url: '',
        login_identifier: '',
        notes: '',
        ...defaultMetadata,
    });
    const { data, errors, setData, processing } = form;
    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform((value) => ({
            ...value,
            category_id: value.category_id || null,
            installment_count: value.commitment_kind === 'installment' ? value.installment_count || null : null,
            trial_ends_on: value.trial_ends_on || null,
            renewal_review_on: value.renewal_review_on || null,
            cancellation_deadline_on: value.cancellation_deadline_on || null,
        }));
        form.post('/subscriptions');
    }

    function errorFor(key: keyof typeof data) {
        return <FormFieldError id={`error-${key}`} message={errors[key]} />;
    }

    return (
        <>
            <Head title="Novo compromisso" />
            <div className="mx-auto max-w-3xl space-y-5">
                <Link className="text-sm text-emerald-200 hover:underline" href="/subscriptions">Voltar aos compromissos</Link>
                <header>
                    <h1 className="text-3xl font-semibold tracking-tight text-white">Novo compromisso</h1>
                    <p className="mt-2 text-sm text-zinc-400">Quatro dados para começar. Os detalhes podem ser preenchidos depois.</p>
                </header>
                <form onSubmit={handleSubmit} className="ledger-panel space-y-6 p-4 sm:p-7">
                    <div className="grid gap-5 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <label className={label} htmlFor="new-name">Nome</label>
                            <input className={field} id="new-name" required maxLength={255} placeholder="Ex.: Spotify" value={data.name} onChange={(event) => setData('name', event.target.value)} aria-invalid={!!errors.name} aria-describedby={errors.name ? 'error-name' : undefined} />
                            {errorFor('name')}
                        </div>
                        <div>
                            <label className={label} htmlFor="new-price">Valor estimado (R$)</label>
                            <input className={field} id="new-price" required type="number" min="0" max="999999.99" step="0.01" inputMode="decimal" placeholder="0,00" value={data.price} onChange={(event) => setData('price', event.target.value)} aria-invalid={!!errors.price} aria-describedby={errors.price ? 'error-price' : undefined} />
                            {errorFor('price')}
                        </div>
                        <div>
                            <label className={label} htmlFor="new-billing_cycle_id">Ciclo de cobrança</label>
                            <select className={field} required id="new-billing_cycle_id" value={data.billing_cycle_id} onChange={(event) => setData('billing_cycle_id', event.target.value)} aria-invalid={!!errors.billing_cycle_id} aria-describedby={errors.billing_cycle_id ? 'error-billing_cycle_id' : undefined}>
                                <option value="">Selecione</option>
                                {billingCycles.map((cycle) => <option key={cycle.id} value={cycle.id}>{cycle.name}</option>)}
                            </select>
                            {errorFor('billing_cycle_id')}
                        </div>
                        <div className="sm:col-span-2">
                            <label className={label} htmlFor="new-first_due_date">Próximo vencimento</label>
                            <input className={field} id="new-first_due_date" required type="date" value={data.first_due_date} onChange={(event) => setData('first_due_date', event.target.value)} aria-invalid={!!errors.first_due_date} aria-describedby={errors.first_due_date ? 'error-first_due_date' : 'due-hint'} />
                            <p className="mt-2 text-xs text-zinc-400" id="due-hint">A data informada será usada para prever cobranças futuras; não registra pagamento.</p>
                            {errorFor('first_due_date')}
                        </div>
                    </div>
                    <details className="rounded-lg border border-white/10 p-4" open={Object.keys(errors).some((key) => key !== "name" && key !== "price" && key !== "billing_cycle_id" && key !== "first_due_date") || undefined}>
                        <summary className="min-h-11 cursor-pointer text-sm font-semibold text-emerald-200">Detalhes opcionais</summary>
                        <div className="mt-3 grid gap-5 sm:grid-cols-2">
                            <div>
                                <label className={label} htmlFor="new-category_id">Categoria</label>
                                <select className={field} id="new-category_id" value={data.category_id} onChange={(event) => setData('category_id', event.target.value)} aria-invalid={!!errors.category_id} aria-describedby={errors.category_id ? 'error-category_id' : undefined}>
                                    <option value="">Sem categoria</option>
                                    {categories.map((category) => <option key={category.id} value={category.id}>{category.name}</option>)}
                                </select>{errorFor('category_id')}
                            </div>
                            <div>
                                <label className={label} htmlFor="new-login_identifier">Identificador da conta</label>
                                <input className={field} id="new-login_identifier" value={data.login_identifier} onChange={(event) => setData('login_identifier', event.target.value)} placeholder="E-mail ou nome de usuário" maxLength={255} aria-invalid={!!errors.login_identifier} aria-describedby={errors.login_identifier ? 'error-login_identifier' : undefined} />{errorFor('login_identifier')}
                                <p className="mt-1 text-xs text-zinc-400">Nunca informe sua senha.</p>
                            </div>
                            <div>
                                <label className={label} htmlFor="new-service_url">URL do serviço</label>
                                <input className={field} type="url" maxLength={255} id="new-service_url" placeholder="https://exemplo.com" value={data.service_url} onChange={(event) => setData('service_url', event.target.value)} aria-invalid={!!errors.service_url} aria-describedby={errors.service_url ? 'error-service_url' : undefined} />{errorFor('service_url')}
                            </div>
                            <div className="sm:col-span-2">
                                <label className={label} htmlFor="new-notes">Observações</label>
                                <textarea className={field + ' min-h-24 py-3'} id="new-notes" maxLength={255} value={data.notes} onChange={(event) => setData('notes', event.target.value)} aria-invalid={!!errors.notes} aria-describedby={errors.notes ? 'error-notes' : undefined} />{errorFor('notes')}
                            </div>
                        </div>
                        <div className="mt-5 border-t border-white/10 pt-5"><CommitmentMetadata prefix="new" value={data} errors={errors} onChange={(values) => setData((previous) => ({ ...previous, ...values }))} /></div>
                    </details>
                    {Object.keys(errors).length > 0 && <p role="alert" className="text-sm text-rose-200">Revise os campos indicados, inclusive nos detalhes opcionais.</p>}
                    <div className="flex flex-wrap justify-end gap-2 border-t border-white/10 pt-5">
                        <Link className="ledger-secondary" href="/subscriptions">Cancelar</Link>
                        <button type="submit" className="ledger-primary" disabled={processing}>{processing ? 'Salvando…' : 'Criar compromisso'}</button>
                    </div>
                </form>
            </div>
        </>
    );
}
NewSubscription.layout = (page: ReactNode) => <MainLayout>{page}</MainLayout>;
