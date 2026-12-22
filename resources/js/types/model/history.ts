import { Subscription } from "./subscription"

export type History = {
    id: number;
    amount: number | string;
    verification_status?: 'confirmed' | 'legacy_unverified' | null;
    billing_occurrence_id?: number | null;
    event_date: string;
    type: 'A' | 'C' | 'P' | 'R';
    subscription: Subscription;
}