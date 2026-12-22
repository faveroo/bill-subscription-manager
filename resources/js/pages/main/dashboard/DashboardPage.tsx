import { Link, usePage } from '@inertiajs/react';
import type { PageProps } from '@/types/pages/dashboard';
import OccurrenceList, { centsLabel } from '@/components/billing/OccurrenceList';
import { IconPlus } from './components/Icons';
import MyCalendar from './components/Calendar';
import { parseDateOnly } from './lib/date';

export default function DashboardPage() {
    const { props } = usePage<PageProps>();
    const occurrences = props.occurrences ?? [];
    const overdue = occurrences.filter((item) => item.status === 'overdue');
    const pending = occurrences.filter((item) => item.status === 'pending');
    const paid = occurrences.filter((item) => item.status === 'paid');
    const totals = props.ledgerTotals ?? { paid_cents: 0, pending_cents: 0, overdue_cents: 0 };
    const userName = props.auth?.user?.name;
    const deadlineLabels = { trial_end: "Fim do teste grátis", renewal_review: "Revisar renovação", cancellation_deadline: "Prazo de cancelamento" };
    const deadlines = props.decisionDeadlines ?? [];
    const civilDate = parseDateOnly(props.ledgerToday) ?? new Date();
    const month = new Intl.DateTimeFormat('pt-BR', { month: 'long', year: 'numeric' }).format(civilDate);

    return (
        <div className="space-y-7 text-zinc-100">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p className="text-sm text-zinc-300">Olá{userName ? `, ${userName}` : ''}.</p>
                    <h1 className="mt-2 text-3xl font-semibold tracking-tight text-white sm:text-4xl">Visão geral</h1>
                    <p className="mt-2 text-sm text-zinc-400">Acompanhe vencimentos e registre o que já foi pago.</p>
                </div>
                <Link className="ledger-primary" href="/subscriptions/new">
                    <IconPlus className="h-5 w-5" /> Novo compromisso
                </Link>
            </header>
            <section aria-labelledby="month-summary">
                <div className="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="month-summary" className="text-xl font-semibold capitalize">{month}</h2>
                    <p className="text-xs text-zinc-400">Valores pelo vencimento no mês</p>
                </div>
                <div className="ledger-panel ledger-summary">
                    <div className="p-5 sm:p-6">
                        <p className="text-sm font-medium text-zinc-300">Pagamento registrado</p>
                        <p className="ledger-amount mt-3 text-3xl font-semibold text-white sm:text-4xl">{centsLabel(totals.paid_cents)}</p>
                        <p className="mt-2 text-xs text-zinc-300">Confirmado por você para cobranças deste mês</p>
                    </div>
                    <div className="p-5 sm:p-6">
                        <p className="text-sm font-medium text-zinc-400">A vencer (estimativa)</p>
                        <p className="ledger-amount mt-3 text-2xl font-semibold text-white sm:text-3xl">{centsLabel(totals.pending_cents)}</p>
                        <p className="mt-2 text-xs text-zinc-400">Ainda não confirmado</p>
                    </div>
                    <div className="p-5 sm:p-6">
                        <p className="text-sm font-medium text-zinc-400">Vencido sem confirmação</p>
                        <p className="ledger-amount mt-3 text-2xl font-semibold text-rose-200 sm:text-3xl">{centsLabel(totals.overdue_cents)}</p>
                        <p className="mt-2 text-xs text-zinc-400">Não comprova atraso bancário</p>
                    </div>
                </div>
            </section>
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
                <div className="min-w-0 space-y-5">
                    <section className="ledger-panel">
                        <div className="border-b border-white/10 p-5"><h2 className="text-xl font-semibold">Decisões e prazos</h2><p className="mt-1 text-sm text-zinc-400">Datas informadas por você: próximos 30 dias e prazos anteriores que ainda constam no compromisso.</p></div>
                        {deadlines.length ? <ul className="divide-y divide-white/10">{deadlines.map((deadline) => <li key={`${deadline.subscription_id}-${deadline.kind}-${deadline.due_date}`} className="flex flex-wrap items-center justify-between gap-3 p-4 sm:px-5"><div className="min-w-0"><p className="text-sm font-semibold break-words">{deadline.name}</p><p className="mt-1 text-sm text-zinc-300">{deadlineLabels[deadline.kind]} · {deadline.due_date.split('-').reverse().join('/')}</p><p className={`mt-1 text-xs ${deadline.status === 'overdue' ? 'text-rose-200' : 'text-zinc-400'}`}>{deadline.status === 'overdue' ? 'Data passou: confira a situação' : 'Data planejada'}</p></div><Link href={`/subscriptions/${deadline.subscription_id}`} className="ledger-secondary">Revisar compromisso</Link></li>)}</ul> : <p className="p-5 text-sm text-zinc-400">Nenhum prazo de decisão informado para revisar agora. Adicione datas nos detalhes do compromisso.</p>}
                        {props.decisionDeadlinesTruncated && <p className="border-t border-white/10 p-4 text-xs text-zinc-400">Exibindo os primeiros 100 prazos. Consulte as outros compromissos para revisar suas datas.</p>}
                        <p className="border-t border-white/10 px-5 py-3 text-xs text-zinc-400">O Vencilo não cancela, renova ou verifica contratos automaticamente.</p>
                    </section>
                    <section className="ledger-panel">
                        <div className="border-b border-white/10 p-5">
                            <h2 className="text-xl font-semibold text-white">Precisa de atenção</h2>
                            <p className="mt-1 text-sm text-zinc-400">Vencimentos sem confirmação, inclusive de meses anteriores.</p>
                        </div>
                        {overdue.length ? <OccurrenceList occurrences={overdue} /> : <p className="p-5 text-sm text-zinc-400">Nenhum vencimento anterior pendente de confirmação.</p>}
                    </section>
                    <section className="ledger-panel">
                        <div className="flex flex-wrap justify-between gap-2 border-b border-white/10 p-5">
                            <div><h2 className="text-xl font-semibold text-white">Próximas cobranças</h2><p className="mt-1 text-sm text-zinc-400">Previsões deste mês, não pagamentos.</p></div>
                            <Link href="/subscriptions" className="text-sm text-emerald-200 hover:underline">Todos os compromissos</Link>
                        </div>
                        {!occurrences.length && !(props.totalSubscriptions ?? 0) ? <div className="p-5"><p className="font-medium">Comece pela seu primeiro compromisso.</p><p className="mt-2 text-sm text-zinc-400">Informe nome, valor estimado, ciclo e vencimento. Os detalhes são opcionais.</p><Link className="ledger-primary mt-4" href="/subscriptions/new">Adicionar compromisso</Link></div> : <OccurrenceList occurrences={pending} />}
                    </section>
                    {paid.length > 0 && <section className="ledger-panel"><div className="border-b border-white/10 p-5"><h2 className="text-xl font-semibold">Pagamentos registrados</h2><p className="mt-1 text-sm text-zinc-400">Confirmações manuais deste mês.</p></div><OccurrenceList occurrences={paid} /></section>}
                </div>
                <section className="ledger-panel min-w-0 p-4 sm:p-6">
                    <div className="mb-5"><h2 className="text-xl font-semibold text-white">Agenda de cobranças</h2><p className="mt-1 text-sm text-zinc-400">Selecione um dia para consultar os eventos.</p></div>
                    <MyCalendar events={props.events ?? {}} initialDate={civilDate} key={props.ledgerToday} />
                </section>
            </div>
        </div>
    );
}
