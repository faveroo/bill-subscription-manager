import { formatCurrencyBRL } from '@/lib/utils';

type HistoryType = 'R' | 'C' | 'P' | 'A';

export const historyMeta: Record<HistoryType, {
    label: string;
    description: (item: any, billing_cycle: any) => string;
    className: string;
}> = {
    A: {
        label: 'Assinatura ativada',
        className: 'bg-blue-500/10 text-blue-400',
        description: (item, billing_cycle) => `A assinatura foi ativada. A cobrança de ${formatCurrencyBRL(item.amount)} por ciclo não comprova pagamento.`,
    },
    C: {
        label: 'Assinatura cancelada',
        className: 'bg-red-500/10 text-red-400',
        description: () => 'A assinatura foi cancelada e não haverá novas cobranças.',
    },
    P: {
        label: 'Registro legado não confirmado',
        className: 'bg-amber-500/10 text-amber-200',
        description: (item) => `Registro histórico de ${formatCurrencyBRL(item.amount)} sem confirmação manual.`,
    },
    R: {
        label: 'Assinatura Reativada',
        className: 'bg-yellow-500/10 text-yellow-400',
        description: () => 'A assinatura foi ativada novamente.',
    }
};