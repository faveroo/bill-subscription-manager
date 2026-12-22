import { Link, usePage } from '@inertiajs/react';
import type { PageProps } from '@/types/pages/dashboard';
import { getSubscriptionIcon } from '@/icons/subscriptionIcons';
import { IconArrowRight, IconPlus, IconWallet } from './components/Icons';
import { parseDateOnly } from './lib/date';
import MyCalendar from './components/Calendar';

const money = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const dayMonth = new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: 'short' });

export default function DashboardPage() {
    const { props } = usePage<PageProps>();
    const subscriptions = [...(props.subscriptions ?? [])].sort((a, b) =>
        (a.next_billing_date ?? '').localeCompare(b.next_billing_date ?? ''),
    );
    const userName = props.auth?.user?.name;

    return (
        <div className="space-y-7 text-zinc-100">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p className="text-sm text-zinc-300">Olá{userName ? `, ${userName}` : ''}.</p>
                    <h1 className="mt-2 text-3xl font-semibold tracking-tight text-white sm:text-4xl">Visão geral</h1>
                    <p className="mt-2 text-sm capitalize text-zinc-400">
                        {new Intl.DateTimeFormat('pt-BR', { dateStyle: 'full' }).format(new Date())}
                    </p>
                </div>
                <Link className="ledger-primary" href="/subscriptions/new">
                    <IconPlus className="h-5 w-5" /> Nova assinatura
                </Link>
            </header>
            <section aria-label="Resumo das assinaturas" className="ledger-panel ledger-summary">
                <div className="p-5 sm:p-6">
                    <p className="text-sm font-medium text-zinc-300">Cobranças ativas</p>
                    <p className="ledger-amount mt-3 text-3xl font-semibold text-white sm:text-4xl">{money.format(props.valueOfSubscriptions ?? 0)}</p>
                    <p className="mt-2 text-xs text-zinc-300">Soma dos valores por ciclo</p>
                </div>
                <div className="p-5 sm:p-6">
                    <p className="text-sm font-medium text-zinc-400">Assinaturas ativas</p>
                    <p className="ledger-amount mt-3 text-3xl font-semibold text-white">{props.totalSubscriptions ?? 0}</p>
                    <Link href="/subscriptions" className="mt-2 inline-flex items-center gap-1 text-xs text-emerald-200 hover:underline">Ver assinaturas <IconArrowRight className="h-3.5 w-3.5" /></Link>
                </div>
                <div className="p-5 sm:p-6">
                    <p className="text-sm font-medium text-zinc-400">Projeção anual</p>
                    <p className="ledger-amount mt-3 text-2xl font-semibold text-white sm:text-3xl">{money.format(props.totalAnnually ?? 0)}</p>
                    <p className="mt-2 text-xs text-zinc-400">Estimativa de cobranças do ano</p>
                </div>
            </section>
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)]">
                <section className="ledger-panel min-w-0 p-4 sm:p-6">
                    <div className="mb-5">
                        <h2 className="text-xl font-semibold text-white">Agenda de cobranças</h2>
                        <p className="mt-1 text-sm text-zinc-400">Selecione um dia para consultar os eventos.</p>
                    </div>
                    <MyCalendar events={props.events ?? {}} />
                </section>
                <section className="ledger-panel min-w-0">
                    <div className="flex flex-wrap items-start justify-between gap-2 border-b border-white/10 p-5">
                        <div>
                            <h2 className="text-xl font-semibold text-white">Próximos vencimentos</h2>
                            <p className="mt-1 text-sm text-zinc-400">{subscriptions.length} assinatura(s)</p>
                        </div>
                        <Link href="/subscriptions" className="text-sm text-emerald-200 hover:underline">Ver todas</Link>
                    </div>
                    {subscriptions.length ? (
                        <ul className="divide-y divide-white/10">
                            {subscriptions.map((sub) => {
                                const nextDate = parseDateOnly(sub.next_billing_date);
                                return (
                                    <li key={sub.id}>
                                        <Link href={`/subscriptions/${sub.id}`} className="flex items-center gap-3 p-4 hover:bg-white/5 sm:px-5">
                                            <span className="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-zinc-800 text-zinc-200">{getSubscriptionIcon(sub.name, { size: 20 }) ?? <IconWallet className="h-5 w-5" />}</span>
                                            <span className="min-w-0 flex-1">
                                                <span className="block truncate text-sm font-semibold text-white">{sub.name}</span>
                                                <span className="mt-1 block text-xs text-zinc-400">{nextDate ? dayMonth.format(nextDate) : 'Sem data'}{sub.billing_cycle ? ` · ${sub.billing_cycle.name}` : ''}</span>
                                            </span>
                                            <span className="ledger-amount shrink-0 text-sm font-semibold text-white">{money.format(sub.price)}</span>
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    ) : (
                        <div className="p-6">
                            <p className="text-sm font-semibold text-white">Nenhuma assinatura próxima</p>
                            <p className="mt-1 text-sm text-zinc-400">Aqui aparecerão cobranças futuras.</p>
                            <Link className="mt-4 inline-block text-sm text-emerald-200 hover:underline" href="/subscriptions/new">Cadastrar assinatura</Link>
                        </div>
                    )}
                </section>
            </div>
        </div>
    );
}
