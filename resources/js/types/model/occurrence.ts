export type BillingOccurrence = {
    id: number;
    subscription_id: number;
    installment_index: number;
    name: string;
    due_date: string;
    amount_cents: number;
    paid_at: string | null;
    paid_amount_cents: number | null;
    status: 'pending' | 'overdue' | 'paid';
};

export type LedgerTotals = {
    paid_cents: number;
    pending_cents: number;
    overdue_cents: number;
};
