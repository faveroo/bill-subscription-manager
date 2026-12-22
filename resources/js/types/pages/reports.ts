import type { CommitmentKind } from '@/components/subscriptions/CommitmentMetadata';

export type ReportPeriod = 'current' | 'previous' | '30' | '90' | '365';
export type ReportTotals = {
    due_cents: number;
    confirmed_cents: number;
    pending_cents: number;
    overdue_cents: number;
    projected_cents: number;
};
export type ReportProps = {
    period: ReportPeriod;
    periodStart: string;
    periodEnd: string;
    ledgerToday: string;
    totals: ReportTotals;
    reportRows: (ReportTotals & { subscription_id: number; name: string; kind: CommitmentKind })[];
    reportRowsTruncated: boolean;
};
