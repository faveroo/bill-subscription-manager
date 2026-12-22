import { Head, Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import { canonicalBatch, type ImportRow, type ImportBatch as Batch } from '@/lib/imports/batch';
import ImportReceipts, { type ImportReceipt } from '@/components/imports/ImportReceipts';
import MainLayout from '../../layouts/MainLayout';
import { candidatesFromTransactions, dateIso, MAX_BYTES, parseAmount, parseCsv, parseOfx, type Candidate, type ParsedTransactions } from '@/lib/imports/transactions';

type Cycle = { id: number; name: string };
type Props = { billingCycles: Cycle[]; minDueDate: string; maxDueDate: string; ledgerToday: string; importBatches: ImportReceipt[] };
type Draft = Candidate & { selected: boolean; amount: string; cycleId: string };
type Result = { imported_count: number; subscription_ids: number[]; replayed: boolean };
const MAX_BATCH = 100;
const PAGE_SIZE = 20;
const field = 'h-11 w-full rounded-lg border border-white/10 bg-zinc-800 px-3 text-sm text-white';

function amountString(cents: number) {
    return (cents / 100).toFixed(2).replace('.', ',');
}
function labelDate(date: string) {
    return date.split('-').reverse().join('/');
}

export default function Imports({ billingCycles, minDueDate, maxDueDate, ledgerToday, importBatches }: Props) {
    const [sign, setSign] = useState<'positive' | 'negative'>('negative');
    const [drafts, setDrafts] = useState<Draft[]>([]);
    const [stats, setStats] = useState<Pick<ParsedTransactions, 'issues' | 'ignored'> & { count: number } | null>(null);
    const [page, setPage] = useState(0);
    const [error, setError] = useState('');
    const [success, setSuccess] = useState<Result | null>(null);
    const [busy, setBusy] = useState(false);
    const [reversalBusy, setReversalBusy] = useState(false);
    const [pendingBatch, setPendingBatch] = useState<Batch | null>(null);
    const [pastApproved, setPastApproved] = useState(false);
    const [conflict, setConflict] = useState(false);
    const inputRef = useRef<HTMLInputElement>(null);
    const selected = drafts.filter((draft) => draft.selected);
    const locked = busy || reversalBusy || pendingBatch !== null;
    const includesPast = selected.some((draft) => draft.first_due_date && draft.first_due_date < ledgerToday);
    useEffect(() => {
        if (!pendingBatch) return;
        const warn = (event: BeforeUnloadEvent) => { event.preventDefault(); };
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [pendingBatch]);

    function clear() {
        if (locked) return;
        setDrafts([]); setStats(null); setError(''); setSuccess(null); setPage(0); setPastApproved(false); setConflict(false);
        if (inputRef.current) inputRef.current.value = '';
    }

    async function load(file: File | undefined) {
        if (!file || locked) return;
        clear();
        if (file.size > MAX_BYTES) { setError('O arquivo excede o limite de 1 MiB. Exporte um período menor.'); return; }
        setBusy(true);
        try {
            const isOfx = /\.ofx$/i.test(file.name);
            if (!isOfx && !/\.csv$/i.test(file.name)) throw new Error('Escolha um arquivo .csv ou .ofx.');
            const text = await file.text();
            const parsed = isOfx ? parseOfx(text) : parseCsv(text, sign);
            setStats({ count: parsed.transactions.length, ignored: parsed.ignored, issues: parsed.issues });
            setDrafts(candidatesFromTransactions(parsed.transactions).map((candidate) => ({
                ...candidate, selected: false, amount: amountString(candidate.amount_cents),
                first_due_date: candidate.first_due_date && candidate.first_due_date >= ledgerToday ? candidate.first_due_date : '',
                cycleId: String(billingCycles.find((cycle) => cycle.name === candidate.cycle)?.id ?? ''),
            })));
        } catch (caught) {
            setError(caught instanceof Error ? caught.message : 'Não foi possível ler o arquivo.');
        } finally {
            setBusy(false);
            if (inputRef.current) inputRef.current.value = '';
        }
    }

    function update(id: string, values: Partial<Draft>) {
        if (locked) return;
        setDrafts((previous) => previous.map((draft) => draft.id === id ? { ...draft, ...values } : draft));
        setError(''); setPastApproved(false);
    }

    function validatedRows(): ImportRow[] | null {
        if (!selected.length || selected.length > MAX_BATCH) { setError('Selecione de 1 a 100 compromissos para importar.'); return null; }
        if (includesPast && !pastApproved) { setError('Confirme que deseja cadastrar vencimentos anteriores, que ficarão sem confirmação de pagamento.'); return null; }
        const rows: ImportRow[] = [];
        for (const draft of selected) {
            const name = draft.name.trim();
            const cents = parseAmount(draft.amount);
            const due = dateIso(draft.first_due_date);
            const cycle = billingCycles.find((entry) => String(entry.id) === draft.cycleId);
            if (!name || name.length > 255 || /[\u0000-\u001f\u007f]/.test(name) || cents === null || cents <= 0 || !cycle || !due || due < minDueDate || due > maxDueDate) {
                setError(`Revise o nome, valor, ciclo e vencimento do compromisso selecionado "${name || 'sem nome'}".`);
                return null;
            }
            rows.push({ name, amount_cents: cents, billing_cycle_id: cycle.id, first_due_date: due });
        }
        return rows;
    }

    async function send(batch: Batch) {
        setPendingBatch(batch); setBusy(true); setError(''); setConflict(false);
        try {
            const response = await fetch('/imports', {
                method: 'POST', credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '' },
                body: JSON.stringify(batch),
            });
            if (response.status === 422) {
                setPendingBatch(null);
                setError('Nenhum registro foi salvo: o servidor rejeitou os dados. Revise nome, valor, ciclo e vencimento.');
                return;
            }
            if (response.status === 409) {
                const data = await response.json().catch(() => null) as { status?: string } | null;
                if (data?.status === 'reversed') {
                    setPendingBatch(null); setConflict(false);
                    setError('Este lote foi revertido anteriormente. Nenhum compromisso foi recriado. Consulte os recibos abaixo.');
                    router.reload({ only: ['importBatches'] });
                    return;
                }
                setPendingBatch(null); setConflict(true);
                setError('Nenhum novo compromisso foi cadastrado: há um conflito com um lote anterior ou compromisso existente. Verifique os compromissos, desmarque conflitos e revise a seleção. Cadastre manualmente uma duplicata que seja intencional.');
                return;
            }
            if (!response.ok) {
                setError('Não foi possível confirmar o resultado do envio. Repetir o mesmo lote é seguro; não altere nem envie outro lote até verificar o resultado.');
                return;
            }
            const result = await response.json() as Result;
            if (!Number.isInteger(result.imported_count) || !Array.isArray(result.subscription_ids) || typeof result.replayed !== 'boolean') throw new Error('Resposta incompatível');
            setSuccess(result); setPendingBatch(null); setDrafts([]); setStats(null); setPage(0);
            router.reload({ only: ['importBatches'] });
        } catch {
            setError('A conexão foi interrompida. O lote pode ter sido recebido: tente novamente com o mesmo identificador para evitar duplicar registros.');
        } finally { setBusy(false); }
    }

    async function confirm() {
        if (locked) return;
        const rows = validatedRows();
        if (!rows) return;
        setBusy(true);
        try { await send(await canonicalBatch(rows)); } catch (caught) { setError(caught instanceof Error ? caught.message : 'Não foi possível identificar o lote.'); } finally { setBusy(false); }
    }

    const visible = drafts.slice(page * PAGE_SIZE, (page + 1) * PAGE_SIZE);
    return (
        <>
            <Head title="Importar compromissos" />
            <div className="mx-auto max-w-5xl space-y-6">
                <header>
                    <h1 className="text-3xl font-semibold tracking-tight text-white">Importar compromissos</h1>
                    <p className="mt-2 text-sm text-zinc-400">Encontre possíveis cobranças recorrentes em um extrato e revise antes de cadastrar.</p>
                </header>
                <section className="ledger-panel space-y-5 p-5 sm:p-7">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div><h2 className="text-xl font-semibold">1. Ler arquivo no navegador</h2><p className="mt-1 text-sm text-zinc-400">CSV ou OFX, até 1 MiB e 1.000 transações.</p></div>
                        <span className="rounded-md border border-emerald-500/20 px-3 py-2 text-xs text-emerald-200">Arquivo permanece neste dispositivo</span>
                    </div>
                    <p className="text-sm leading-relaxed text-zinc-300">O arquivo original, nome do arquivo, identificadores bancários e transações completas não são enviados. Apenas os compromissos que você escolher e revisar serão cadastrados. A importação não confirma pagamentos.</p>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div><label htmlFor="import-sign" className="mb-2 block text-sm font-medium">Sinal das despesas no CSV</label><select id="import-sign" className={field} value={sign} disabled={locked || drafts.length > 0} onChange={(event) => setSign(event.target.value as 'positive' | 'negative')}><option value="negative">Valores negativos são despesas</option><option value="positive">Valores positivos são despesas</option></select><p className="mt-1 text-xs text-zinc-400">OFX sempre usa débitos negativos.</p></div>
                        <div><label htmlFor="import-file" className="mb-2 block text-sm font-medium">Arquivo CSV ou OFX</label><input ref={inputRef} id="import-file" type="file" accept=".csv,.ofx,text/csv,application/x-ofx" className="block w-full rounded-lg border border-white/10 bg-zinc-800 p-2 text-sm file:mr-3 file:rounded file:border-0 file:bg-zinc-700 file:px-3 file:py-2 file:text-white" disabled={locked} onChange={(event) => void load(event.target.files?.[0])} /></div>
                    </div>
                    <details className="rounded-lg border border-white/10 p-3">
                        <summary className="cursor-pointer text-sm font-medium text-emerald-200">Formato aceito e exemplos</summary>
                        <p className="mt-3 text-sm text-zinc-400">CSV em UTF-8 com as colunas data, descrição e valor (ou date, merchant, amount). Separe por ponto e vírgula ou vírgula; valores decimais com vírgula devem estar entre aspas se o separador também for vírgula. Datas DD/MM/AAAA ou AAAA-MM-DD.</p>
                        <pre className="mt-3 overflow-x-auto rounded-lg bg-zinc-950 p-3 text-xs text-zinc-200">{'data;descrição;valor\n15/10/2026;Serviço Exemplo;-24,90\n15/11/2026;Serviço Exemplo;-24,90'}</pre>
                        <p className="mt-3 text-sm text-zinc-400">OFX: um extrato com BANKTRANLIST, STMTTRN, DTPOSTED, TRNAMT e NAME. Não suporta DTD, entidades externas, múltiplos extratos, scripts ou texto não UTF-8.</p>
                    </details>
                </section>
                {stats && <section className="ledger-panel space-y-5 p-5 sm:p-7">
                    <div><h2 className="text-xl font-semibold">2. Revisar e selecionar</h2><p className="mt-1 text-sm text-zinc-400">Sugestões baseadas em nome normalizado, valor exato e intervalo observado. Nenhuma é escolhida automaticamente. Sugestões vencidas ficam sem data para revisão. Reimportações com a mesma seleção são reconhecidas; se alterar os dados, confira os compromissos já existentes para evitar duplicatas.</p></div>
                    <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        {[['Despesas lidas', stats.count], ['Ignoradas (sinal)', stats.ignored], ['Inválidas', stats.issues.length], ['Sugestões / registros', drafts.length]].map(([title, count]) => <div key={title} className="rounded-lg border border-white/10 p-3"><p className="text-xs text-zinc-400">{title}</p><p className="ledger-amount mt-2 text-2xl font-semibold">{count}</p></div>)}
                    </div>
                    {!!stats.issues.length && <details className="rounded-lg border border-amber-500/20 bg-amber-500/5 p-4"><summary className="cursor-pointer text-sm text-amber-200">{stats.issues.length} registro(s) não puderam ser lidos</summary><ul className="mt-3 max-h-52 space-y-1 overflow-auto text-sm text-zinc-300">{stats.issues.map((issue, index) => <li key={index}>{issue}</li>)}</ul></details>}
                    {!drafts.length && <p className="text-sm text-zinc-400">Nenhuma despesa encontrada. Verifique o formato e o sinal dos valores.</p>}
                    <ul className="divide-y divide-white/10">
                        {visible.map((draft) => <li key={draft.id} className="py-5">
                            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-1 size-5 shrink-0" checked={draft.selected} disabled={locked || (!draft.selected && selected.length >= MAX_BATCH)} onChange={(event) => update(draft.id, { selected: event.target.checked })} /><span><span className="block font-semibold text-white break-words">{draft.name}</span><span className="block text-xs text-zinc-400">{draft.evidence}</span></span></label>
                            <details className="ml-8 text-xs text-zinc-400"><summary className="cursor-pointer">Datas observadas ({draft.samples})</summary><p className="mt-2 break-words">{draft.dates.map(labelDate).join(', ')}</p></details>
                            <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <div><label htmlFor={`${draft.id}-name`} className="mb-1 block text-sm">Nome para cadastro</label><input id={`${draft.id}-name`} className={field} value={draft.name} maxLength={255} disabled={locked} onChange={(event) => update(draft.id, { name: event.target.value })} /></div>
                                <div><label htmlFor={`${draft.id}-amount`} className="mb-1 block text-sm">Valor estimado (R$)</label><input id={`${draft.id}-amount`} className={field} inputMode="decimal" value={draft.amount} disabled={locked} onChange={(event) => update(draft.id, { amount: event.target.value })}/></div>
                                <div><label htmlFor={`${draft.id}-cycle`} className="mb-1 block text-sm">Ciclo</label><select id={`${draft.id}-cycle`} className={field} value={draft.cycleId} disabled={locked} onChange={(event) => update(draft.id, { cycleId: event.target.value })}><option value="">Definir ciclo</option>{billingCycles.map((cycle) => <option key={cycle.id} value={cycle.id}>{cycle.name}</option>)}</select></div>
                                <div><label htmlFor={`${draft.id}-due`} className="mb-1 block text-sm">Vencimento estimado</label><input id={`${draft.id}-due`} className={field} type="date" min={minDueDate} max={maxDueDate} value={draft.first_due_date} disabled={locked} onChange={(event) => update(draft.id, { first_due_date: event.target.value })} /></div>
                            </div>
                            <p className="mt-2 text-xs text-zinc-400">Confira o nome (remova identificadores pessoais), o ciclo e a data. Os dados são estimativas, não comprovantes.</p>
                        </li>)}
                    </ul>
                    {drafts.length > PAGE_SIZE && <nav aria-label="Paginação da revisão" className="flex flex-wrap items-center justify-between gap-2"><button className="ledger-secondary" disabled={page === 0} onClick={() => setPage(page - 1)}>Anterior</button><span className="text-sm text-zinc-400">Página {page + 1} de {Math.ceil(drafts.length / PAGE_SIZE)}</span><button className="ledger-secondary" disabled={(page + 1) * PAGE_SIZE >= drafts.length} onClick={() => setPage(page + 1)}>Próxima</button></nav>}
                    {includesPast && <label className="flex items-start gap-3 rounded-lg border border-amber-500/20 p-3 text-sm text-amber-200"><input type="checkbox" className="mt-1 size-5 shrink-0" checked={pastApproved} disabled={locked} onChange={(event) => setPastApproved(event.target.checked)} /> Confirmo que os vencimentos anteriores ficarão registrados como vencidos sem confirmação, não como pagamentos.</label>}
                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-white/10 pt-4">
                        <p className="text-sm text-zinc-300" role="status">{selected.length} selecionado(s) de até {MAX_BATCH}. Nenhum pagamento será marcado.</p>
                        <button className="ledger-primary" disabled={locked || selected.length === 0 || (includesPast && !pastApproved)} type="button" onClick={confirm}>Confirmar importação ({selected.length})</button>
                    </div>
                </section>}
                {error && <div className="ledger-panel p-4" role="alert"><p className="text-sm text-rose-200">{error}</p>{pendingBatch && !conflict && <button type="button" className="ledger-secondary mt-3" disabled={busy} onClick={() => void send(pendingBatch)}>Tentar novamente com o mesmo lote</button>}{conflict && <div className="mt-3 flex flex-wrap gap-2"><a href="/subscriptions" target="_blank" rel="noopener noreferrer" className="ledger-secondary">Verificar compromissos existentes</a><button type="button" className="ledger-secondary" onClick={() => { if (window.confirm('Você já verificou os compromissos existentes? Esta ação descarta a revisão local sem criar nada.')) { setPendingBatch(null); setConflict(false); setDrafts([]); setStats(null); setError(''); } }}>Descartar revisão local</button></div>}</div>}
                {success && <section className="ledger-panel space-y-3 p-5" role="status"><h2 className="text-xl font-semibold text-emerald-200">Importação concluída</h2><p className="text-sm">{success.imported_count} compromisso(s) cadastrado(s). {success.replayed ? 'O lote já havia sido processado; nenhum registro duplicado foi criado.' : 'Nenhum pagamento foi confirmado.'}</p><Link href="/subscriptions" className="ledger-primary">Ver compromissos</Link></section>}
                <ImportReceipts receipts={importBatches} disabled={busy || pendingBatch !== null} onBusyChange={setReversalBusy} />
                <section className="ledger-panel flex flex-wrap items-center justify-between gap-3 p-5"><div><h2 className="font-semibold">Exportar meus dados</h2><p className="mt-1 text-sm text-zinc-400">Registros previstos e confirmados, identificados por origem e situação.</p></div><div className="flex flex-wrap gap-2"><a href="/exports/ledger?format=csv" className="ledger-secondary">Baixar CSV</a><a href="/exports/ledger?format=json" className="ledger-secondary">Baixar JSON</a></div></section>
            </div>
        </>
    );
}
Imports.layout = (page: ReactNode) => <MainLayout>{page}</MainLayout>;
