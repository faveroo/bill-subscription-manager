# Billing ledger (Sprint 1)

The subscription describes a commitment, not a payment. Recurrence produces
dated estimates in integer cents; only a signed-in owner's explicit confirmation
creates a paid occurrence, actual amount and linked verified history entry.
No bank operation or automatic payment occurs.

- Migration preserves every legacy billing history row. Historical P events
  without a linked ledger occurrence are `legacy_unverified`; their amounts
  are excluded from confirmed totals. Activation events never prove payment.
- Existing subscriptions start at their stored next due date. The last stored
  billing date supplies the anchor day when available; any earlier historical
  drift cannot be reconstructed. No prior charges or payment facts are inferred.
- The first-due date is an explicit anchor. Weekly, monthly, quarterly and
  annual sequences are anchored to it; shorter months clamp without cumulative
  drift. Finite counts cap the number of scheduled indices.
- Price changes revise future unpaid, nonvoid estimates, including those already
  generated. Due-today, overdue, historical, and confirmed amounts are immutable;
  the earliest affected index is recorded in the price history. A cadence or legacy date edit is rejected once occurrences exist,
  pending a future explicit replan flow.
- The authoritative billing date is the account's reminder timezone (IANA),
  falling back to the application timezone. Dashboard/date rules and price
  or cancellation boundary decisions use that civil date; timestamps are not
  migrated.
- Dashboard totals are scoped to due dates in the displayed month (not cash
  received during that month). Older unpaid occurrences remain actionable in
  the list. Annual estimate uses recorded amounts and projected anchored dues.
- Pausing/cancelling voids only unconfirmed charges from the cancellation day
  onward. Prior overdue commitments stay visible and paid facts are preserved.
  Reactivation restores eligible future voided charges and skips dates that fell
  in the inactive interval; finite installment indices retain original positions.
- Generation executes under a subscription row lock, with a unique
  subscription/index constraint. It is called by the scheduler and as a lazy
  fallback for dashboard/detail views. A per-call budget of 2,000 indices
  and bounded new due-date inputs limit catch-up work; ancient malformed legacy
  schedules require operator review, not guessed charges.
- Confirmation locks the owned subscription and occurrence in a transaction;
  retries with identical amounts or omitted amount return the original
  confirmed result, a divergent amount is refused, and cross-tenant IDs 404.

## Migration and rollback

Back up the complete database before migrating. New tables and columns are
additive; the old schema and history are not removed or rewritten except for
setting new anchor fields. Empty ledger migration rollback is supported; once
financial entries exist, down() refuses to drop them. Recover using an audited
backup or an explicit export-and-restore procedure. Test migration against the
target database before deploying. No production migration was run here.

## Commitment metadata and decisions

Kinds are fixed recurring, variable recurring (the scheduled price is an estimate;
confirm actual cents manually), installment (1–600 scheduled indexes), and
contract. Existing finite schedules become installment; other existing
commitments default to fixed, without inferring contract or variable semantics.

Trial end, renewal review and cancellation-notice deadline are independent
optional, explicitly entered civil dates. They don't change a due date, cancel
anything, create a payment or contact a provider. The decision list shows active
commitments with dates overdue or within 30 days, at most the earliest 100
decisions with a truncation flag. A past date stays visible until changed or
cleared by its owner or the commitment is inactive.

## Reports

Reports are read-only, scoped to the owner's civil dates, and aggregate exact
integer cents. Current/previous are calendar months; rolling 30/90/365 days
include today as the last day. Expected due amounts are based on each
occurrence's recorded amount or the current estimate for missing projected
occurrences. Confirmed amounts are the actual explicit payments attributable
to those due dates, irrespective of payment timestamp; these are not cash-flow
or bank reconciliation reports. Pending and overdue totals include estimates;
`projected_cents` identifies the subset not stored as occurrences. No historical
unverified payment contributes to confirmed amounts. The output includes the
top 200 rows by due amount, while totals cover all owner commitments; truncation
is indicated. Computation uses grouped SQL sums in 200-commitment chunks and
jumps missing recurrence calculations near the requested date window rather
than generating years of history. At most 60 candidate recurrence indices per
commitment are inspected for a report; no occurrence is written by report GET.

All commitment creation acquires the owner row lock inside its database
transaction. Import overlap validation takes the same lock, so ordinary creation
cannot bypass import's owner-scoped concurrency boundary. This does not impose a
global uniqueness rule on deliberately repeated commitments. True row locking
needs integration verification on PostgreSQL; SQLite tests exercise functional
behavior and transaction boundaries, not PostgreSQL concurrent locks.

## Reviewed import reversal

A confirmed import stores an owner-scoped receipt and a digest per commitment
of its initial editable fields, provenance and financial history. Manual
updates/toggles advance a revision counter, including changes later restored;
scheduler-generated unpaid estimates alone do not block reversal. Legacy
receipts without original proof cannot be automatically reversed.

The owner explicitly confirms the entire batch. Under a single transaction,
the server locks the receipt's sorted owner-scoped commitments, then the owner,
and re-reads the receipt. This is consistent with reminder lock order and
serializes import/replay; payment and edit operations lock commitments first.
If any commitment is missing, inactive, modified, paid, has changed history,
or otherwise fails its initial digest, every item remains untouched.

A successful reversal marks the commitments inactive, voids only unconfirmed
occurrence records (including overdue estimates), creates a cancellation
history event, and marks the receipt reversed. No row, payment history or receipt
is deleted, and no real-world subscription cancellation/refund occurs. Retrying
the same reversal returns its existing result; replaying the original batch or
same fingerprint cannot recreate the imports. Reversed commitments cannot be
edited or reactivated through ordinary controls. A distinct restore workflow
would require explicit policy in a future release.

The recent import list contains at most 50 owner receipts. A requestable
reversal is not an assertion that its integrity check will pass; the live check
runs under locks when the user confirms. Migration rollback refuses to drop
any recorded reversal proof; use an audited database backup. Local SQLite
tests cover complete mutation, replay and rollback behavior, not true
PostgreSQL concurrency.
