import type { auth } from '../model/auth';
import type { Subscription } from '../model/subscription';
import type { BillingOccurrence, LedgerTotals } from '../model/occurrence';
import type { Evento } from '../model/event';

export type PageProps = {
    subscriptions?: Subscription[];
    totalSubscriptions?: number;
    valueOfSubscriptions?: number;
    totalAnnually?: number;
    auth?: auth;
    events: Record<string, Evento[]>;
    occurrences: BillingOccurrence[];
    ledgerTotals: LedgerTotals;
    ledgerToday: string;
    decisionDeadlines: { subscription_id: number; name: string; kind: 'trial_end' | 'renewal_review' | 'cancellation_deadline'; due_date: string; status: 'pending' | 'overdue' }[];
    decisionDeadlinesTruncated: boolean;
};
