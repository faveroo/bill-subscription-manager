import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import MainLayout from '../../layouts/MainLayout';

export default function Relatorios() {
    return (
        <>
            <Head title="Relatórios" />
            <div className="mx-auto max-w-3xl space-y-5">
                <header><h1 className="text-3xl font-semibold text-white">Relatórios</h1><p className="mt-2 text-sm text-zinc-400">Entenda a diferença entre previsões de cobranças e pagamentos registrados.</p></header>
                <section className="ledger-panel space-y-4 p-5 sm:p-7">
                    <h2 className="text-xl font-semibold">Resumo do mês</h2>
                    <p className="text-sm text-zinc-300">O dashboard mostra valores previstos e confirmações manuais pelo vencimento do mês. Nenhum valor é verificado pelo banco.</p>
                    <Link href="/dashboard" className="ledger-primary">Abrir visão geral</Link>
                    <p className="text-sm text-zinc-400">Relatórios comparativos por período ainda não estão disponíveis.</p>
                </section>
            </div>
        </>
    );
}
Relatorios.layout = (page: ReactNode) => <MainLayout>{page}</MainLayout>;
