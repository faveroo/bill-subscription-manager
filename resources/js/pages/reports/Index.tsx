import { Head, Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import MainLayout from '../../layouts/MainLayout';
import { centsLabel } from '@/components/billing/OccurrenceList';
import { commitmentLabels } from '@/components/subscriptions/CommitmentMetadata';
import type { ReportPeriod, ReportProps } from '@/types/pages/reports';

const periods: Record<ReportPeriod, string> = {
    current: 'Este mês',
    previous: 'Mês anterior',
    '30': 'Últimos 30 dias',
    '90': 'Últimos 90 dias',
    '365': 'Últimos 365 dias',
};
const dateLabel = (date: string) => date.split('-').reverse().join('/');

export default function Relatorios({ period, periodStart, periodEnd, totals, reportRows, reportRowsTruncated }: ReportProps) {
    return (
        <>
            <Head title="Relatórios" />
            <div className="space-y-6">
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-semibold tracking-tight text-white">Relatórios</h1>
                        <p className="mt-2 text-sm text-zinc-400">Planejamento por vencimento e registros informados por você.</p>
                    </div>
                    <div>
                        <label htmlFor="report-period" className="mb-2 block text-sm font-medium">Período</label>
                        <select id="report-period" className="h-11 w-full min-w-44 rounded-lg border border-white/10 bg-zinc-800 px-3 text-white" value={period} onChange={(event) => router.get('/reports', { period: event.target.value }, { preserveState: false, preserveScroll: true })}>
                            {Object.entries(periods).map(([value, label]) => <option value={value} key={value}>{label}</option>)}
                        </select>
                    </div>
                </header>
                <p className="text-sm text-zinc-300">Vencimentos de <strong>{dateLabel(periodStart)}</strong> a <strong>{dateLabel(periodEnd)}</strong>, inclusive.</p>
                <section aria-label="Totais do período" className="ledger-panel grid grid-cols-1 divide-y divide-white/10 sm:grid-cols-2 lg:grid-cols-4 lg:divide-y-0">
                    {([
                        ['Cobranças previstas', totals.due_cents, 'Soma dos valores estimados pelo vencimento.'],
                        ['Pagamento registrado', totals.confirmed_cents, 'Valores que você confirmou manualmente.'],
                        ['A vencer (estimativa)', totals.pending_cents, 'Vencimentos de hoje em diante sem confirmação.'],
                        ['Vencido sem confirmação', totals.overdue_cents, 'Valores estimados, não comprovação de atraso.'],
                    ] as const).map(([name, cents, caption]) => (
                        <div className="min-w-0 p-5 lg:border-r lg:border-white/10 lg:last:border-0" key={name}>
                            <p className="text-sm text-zinc-300">{name}</p><p className="ledger-amount mt-3 break-words text-2xl font-semibold text-white">{centsLabel(cents)}</p><p className="mt-2 text-xs leading-relaxed text-zinc-400">{caption}</p>
                        </div>
                    ))}
                </section>
                <section className="ledger-panel p-5 sm:p-6">
                    <h2 className="font-semibold text-white">Como ler estes valores</h2>
                    <p className="mt-2 text-sm leading-relaxed text-zinc-300">Os valores estão atribuídos à data de vencimento, mesmo quando o pagamento manual foi registrado em outro mês. O valor pago pode ser diferente do estimado; por isso, as categorias não necessariamente somam o total previsto.</p>
                    <p className="mt-3 text-sm leading-relaxed text-zinc-400">Previsões ainda não geradas: <strong className="text-zinc-200">{centsLabel(totals.projected_cents)}</strong>. Esse valor já está incluído nas cobranças previstas e não deve ser somado novamente. Não há conciliação bancária automática.</p>
                </section>
                <section className="ledger-panel">
                    <div className="border-b border-white/10 p-5"><h2 className="text-xl font-semibold">Por compromisso</h2><p className="mt-1 text-sm text-zinc-400">Valores no período selecionado.</p></div>
                    {reportRows.length ? <ul className="divide-y divide-white/10">
                        {reportRows.map((row) => (
                            <li key={row.subscription_id} className="grid gap-y-3 gap-x-4 p-4 sm:p-5 lg:grid-cols-[minmax(0,1.25fr)_1fr_1fr_1fr_1fr]">
                                <div className="min-w-0">
                                    <Link href={`/subscriptions/${row.subscription_id}`} className="block break-words font-semibold text-emerald-200 hover:underline">{row.name}</Link>
                                    <p className="mt-1 text-xs text-zinc-400">{commitmentLabels[row.kind]}</p>
                                    {row.projected_cents > 0 && <p className="mt-1 text-xs text-zinc-400">Previsão não gerada: {centsLabel(row.projected_cents)}</p>}
                                </div>
                                {([
                                    ['Previsto', row.due_cents], ['Registrado', row.confirmed_cents], ['A vencer', row.pending_cents], ['Vencido sem confirmação', row.overdue_cents],
                                ] as const).map(([title, cents]) => <div className="flex min-w-0 items-baseline justify-between gap-3 lg:block" key={title}><p className="text-xs text-zinc-400">{title}</p><p className="ledger-amount mt-1 break-words text-sm font-semibold text-white">{centsLabel(cents)}</p></div>)}
                            </li>
                        ))}
                    </ul> : <div className="p-5"><p className="text-sm text-zinc-300">Nenhum compromisso com vencimento neste período.</p><Link href="/subscriptions/new" className="mt-3 inline-flex text-sm text-emerald-200 hover:underline">Adicionar compromisso</Link></div>}
                    {reportRowsTruncated && <p className="border-t border-white/10 p-4 text-xs text-zinc-400">Exibindo os primeiros 200 compromissos por valor previsto. Os totais consideram todo o período.</p>}
                </section>
                <section className="ledger-panel flex flex-wrap items-center justify-between gap-3 p-5"><div><h2 className="font-semibold">Exportar seus registros</h2><p className="mt-1 text-sm text-zinc-400">Arquivo completo do histórico, separado por status e origem. Não filtrado pelo período desta tela.</p></div><div className="flex flex-wrap gap-2"><a href="/exports/ledger?format=csv" className="ledger-secondary">CSV</a><a href="/exports/ledger?format=json" className="ledger-secondary">JSON</a></div></section>
            </div>
        </>
    );
}
Relatorios.layout = (page: ReactNode) => <MainLayout>{page}</MainLayout>;
