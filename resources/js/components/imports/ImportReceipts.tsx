import { router } from '@inertiajs/react';
import { useState } from 'react';

export type ImportReceipt = {
    batch_id: string;
    created_at: string;
    imported_count: number;
    status: 'active' | 'reversed' | 'legacy_unverifiable';
    reversed_at: string | null;
    can_reverse: boolean;
    blocked_reason?: string | null;
};

type Props = {
    receipts: ImportReceipt[];
    disabled: boolean;
    onBusyChange: (busy: boolean) => void;
};

const statusLabels = {
    active: 'Importado',
    reversed: 'Revertido',
    legacy_unverifiable: 'Importação antiga · não verificável',
};

function timestamp(value: string) {
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? 'Data indisponível' : date.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
}

export default function ImportReceipts({ receipts, disabled, onBusyChange }: Props) {
    const [review, setReview] = useState<string | null>(null);
    const [approved, setApproved] = useState(false);
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<{ error: boolean; text: string } | null>(null);

    function reviewBatch(id: string) {
        setReview(id); setApproved(false); setNotice(null);
    }

    async function reverse(receipt: ImportReceipt) {
        if (busy || disabled || !approved || review !== receipt.batch_id || !receipt.can_reverse || receipt.status !== 'active') return;
        setBusy(true); onBusyChange(true); setNotice(null);
        try {
            const response = await fetch(`/imports/${encodeURIComponent(receipt.batch_id)}/reverse`, {
                method: 'POST', credentials: 'same-origin',
                headers: {
                    Accept: 'application/json', 'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '',
                },
                body: JSON.stringify({ confirm: true }),
            });
            if (response.status === 409) {
                setNotice({ error: true, text: 'Nenhum compromisso foi revertido. O lote não atende mais às condições de reversão segura; confira os compromissos existentes. Alterações, inativações e pagamentos confirmados impedem a operação.' });
                setReview(null); setApproved(false);
                return;
            }
            if (response.status === 404) {
                setNotice({ error: true, text: 'Este lote não está mais disponível para reversão.' });
                setReview(null); setApproved(false);
                return;
            }
            if (!response.ok) throw new Error('Response failed');
            const result = await response.json() as { status?: string; batch_id?: string; deactivated_count?: number; replayed?: boolean };
            if (result.status !== 'reversed' || result.batch_id !== receipt.batch_id || !Number.isInteger(result.deactivated_count) || typeof result.replayed !== 'boolean') throw new Error('Invalid receipt');
            setReview(null); setApproved(false);
            setNotice({ error: false, text: result.replayed
                ? 'Este lote já havia sido revertido. Nenhuma alteração adicional foi realizada.'
                : `Lote revertido: ${result.deactivated_count} compromisso(s) inativado(s). O histórico permanece disponível.` });
        } catch {
            setNotice({ error: true, text: 'Não foi possível confirmar o resultado da reversão. Confira o status atualizado abaixo antes de tentar novamente; repetir a reversão do mesmo lote não cria alterações adicionais.' });
            setApproved(false);
        } finally {
            router.reload({
                only: ['importBatches'],
                onFinish: () => { setBusy(false); onBusyChange(false); },
            });
        }
    }

    return <section className="ledger-panel space-y-4 p-5 sm:p-7" aria-labelledby="receipts-title">
        <div>
            <h2 id="receipts-title" className="text-xl font-semibold">Lotes importados</h2>
            <p className="mt-1 text-sm text-zinc-400">Últimos 50 lotes. A reversão segura inativa os compromissos importados e anula as cobranças sem confirmação. Não exclui histórico, não cancela serviços externos nem permite reimportar o mesmo lote.</p>
        </div>
        {notice && <p role={notice.error ? 'alert' : 'status'} className={`rounded-lg border p-3 text-sm ${notice.error ? 'border-rose-500/30 text-rose-200' : 'border-emerald-500/20 text-emerald-200'}`}>{notice.text}</p>}
        {!receipts.length && <p className="rounded-lg border border-white/10 p-4 text-sm text-zinc-400">Os recibos de importação aparecerão aqui depois que você confirmar seu primeiro lote.</p>}
        <ul className="divide-y divide-white/10">
            {receipts.map((receipt) => <li key={receipt.batch_id} className="space-y-3 py-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="min-w-0">
                        <p className="font-medium text-white">{receipt.imported_count} compromisso(s) · {timestamp(receipt.created_at)}</p>
                        <p className="mt-1 text-xs text-zinc-400 break-all">Lote {receipt.batch_id}</p>
                        <span className={`mt-2 inline-block rounded-md border px-2 py-1 text-xs ${receipt.status === 'active' ? 'border-emerald-500/20 text-emerald-200' : 'border-white/10 text-zinc-300'}`}>{statusLabels[receipt.status]}</span>
                        {receipt.reversed_at && <p className="mt-1 text-xs text-zinc-400">Revertido em {timestamp(receipt.reversed_at)}</p>}
                    </div>
                    {receipt.status === 'active' && receipt.can_reverse && review !== receipt.batch_id && <button type="button" className="ledger-secondary" disabled={busy || disabled} onClick={() => reviewBatch(receipt.batch_id)}>Reverter lote</button>}
                </div>
                {receipt.status === 'legacy_unverifiable' && <p className="text-sm text-zinc-400">Este lote é anterior ao registro de evidências de reversão. Gerencie seus compromissos individualmente em Compromissos.</p>}
                {receipt.status === 'active' && !receipt.can_reverse && <p className="text-sm text-zinc-400">O lote não pode ser revertido automaticamente. {receipt.blocked_reason || 'Confira os compromissos individualmente.'}</p>}
                {receipt.status === 'active' && receipt.can_reverse && review === receipt.batch_id && <div className="space-y-3 rounded-lg border border-amber-500/30 bg-amber-500/5 p-4" aria-label="Revisar reversão">
                    <h3 className="font-semibold text-amber-100">Confirmar reversão integral</h3>
                    <p className="text-sm text-zinc-300">O servidor verificará os {receipt.imported_count} compromisso(s) do lote. Se algum tiver sido editado, inativado ou tiver pagamento confirmado, nada será revertido. Se todos estiverem intactos, serão inativados e suas cobranças sem confirmação anuladas. O recibo e o histórico serão preservados.</p>
                    <label className="flex min-h-11 items-start gap-3 text-sm text-amber-100"><input type="checkbox" className="mt-1 size-5 shrink-0" checked={approved} onChange={(event) => setApproved(event.target.checked)} disabled={busy || disabled} /><span>Entendo que a reversão não pode ser desfeita pela reimportação do mesmo lote e desejo continuar.</span></label>
                    <div className="flex flex-wrap gap-2">
                        <button type="button" className="ledger-secondary" disabled={busy || disabled} onClick={() => { setReview(null); setApproved(false); }}>Cancelar</button>
                        <button type="button" className="ledger-secondary border-amber-500/40 text-amber-100 disabled:opacity-50" disabled={busy || disabled || !approved} onClick={() => void reverse(receipt)}>{busy ? 'Verificando…' : 'Confirmar reversão'}</button>
                    </div>
                </div>}
            </li>)}
        </ul>
    </section>;
}
