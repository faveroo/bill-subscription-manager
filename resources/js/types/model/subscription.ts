import { BillingCycle } from './billingCycle';
import { category } from './category';

export type Subscription = {
    id: number;
    name: string;
    price: number | string;
    is_active: boolean;
    last_billing?: string | Date;
    next_billing_date: string | null;
    import_reversed_at?: string | null;
    first_due_date?: string | null;
    installment_count?: number | null;
    commitment_kind?: 'fixed' | 'variable' | 'installment' | 'contract';
    trial_ends_on?: string | null;
    renewal_review_on?: string | null;
    cancellation_deadline_on?: string | null;
    billing_cycle?: BillingCycle;
    category?: category;
    service_url: string;
    login_identifier: string;
    notes: string | null;
    total_paid: number | string;
};
