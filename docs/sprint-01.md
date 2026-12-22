# Sprint 01 — Financial trust and decisions

Start: 2026-12-22. Lead: project coordinator. Workstreams: domain, scheduler, UI/UX and independent QA/security.

## Planning
- Domain: additive ledger migration, exact cents, anchored recurrence, confirmation and tenant-owned actions.
- Scheduler: consume ledger service; never emit paid events from scheduled dates. Opt-in, deterministic internal reminders; document worker and scheduler.
- UI/UX: four-field quick creation, decision queue, explicit paid value and distinct planned/overdue states. Preserve the Monthly Ledger visual language and improve accessibility.
- QA: invariant checklist, peer review and CI gate. Report baseline formatting debt separately rather than weaken existing checks.

## Cross-team alignment and checkpoints
- Domain and scheduler agreed on the occurrence generation service and stored due/paid fields, with no automatic confirmation.
- Domain and UI agreed input and output contracts for quick-add, dashboard, occurrence confirmation and reminder preferences.
- QA scrutinized legacy date anchors, voided occurrences, duplicate reminder/confirmation and price changes after future occurrence generation. Domain repaired the projected price consistency issue with regression coverage. QA also flagged civil-date mismatch, stale returned state and request authorization; the integrated fixes were tested.
- Repository renamed from bill-subscription-manager to Vencilo, keeping ID, commits and contributors; preliminary exact-name searches found no conflicting software repository (not trademark clearance).

## Integrated acceptance
- Legacy paid history is visibly unverified; arriving at due date does not confirm payment.
- Repeated generation and alert processing do not duplicate entries.
- Date anchors, finite cycles, price snapshots and user isolation are tested.
- Local browser validates creation, confirmation, settings and dashboard with synthetic data.
- Local acceptance: 22 PHP tests (103 assertions), TypeScript, production build; real registration, three quick-add commitments, manually recorded amount, reminder opt-in persisted, viewport checks 320/390/768/1440 without overflow and no JavaScript page errors.
- CI workflow added; remote CI result pending. Docker daemon and PostgreSQL runtime concurrency were not verified. No production deploy.
