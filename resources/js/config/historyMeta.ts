import { formatCurrencyBRL } from '@/lib/utils';
import type { History } from '@/types/model/history';

export function getHistoryMeta(item: History) {
    const amount = formatCurrencyBRL(Number(item.amount));
    switch (item.type) {
        case 'A':
            return { label: 'Assinatura ativada', className: 'bg-blue-500/10 text-blue-200', description: `Assinatura ativada com valor estimado de ${amount} por ciclo. Não comprova pagamento.` };
        case 'C':
            return { label: 'Assinatura inativada', className: 'bg-rose-500/10 text-rose-200', description: 'A assinatura foi inativada.' };
        case 'R':
            return { label: 'Assinatura reativada', className: 'bg-yellow-500/10 text-yellow-200', description: 'A assinatura foi ativada novamente.' };
        case 'P':
            return item.verification_status === 'confirmed'
                ? { label: 'Pagamento registrado', className: 'bg-emerald-500/10 text-emerald-200', description: `Registro manual de pagamento de ${amount}, sem confirmação bancária.` }
                : { label: 'Registro legado não confirmado', className: 'bg-amber-500/10 text-amber-200', description: `Registro histórico de ${amount} sem confirmação manual.` };
        default:
            return { label: 'Evento', className: 'bg-white/5 text-zinc-300', description: 'Evento histórico.' };
    }
}
