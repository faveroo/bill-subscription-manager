# Vencilo roadmap

**Product promise:** antecipe suas contas, confirme o que foi pago e tome decisões antes da renovação.

This is an open-source, privacy-focused recurring commitments planner. It does not initiate payments, cancel contracts, or connect to banks in the initial version.

| Sprint | Scope | Gate |
| --- | --- | --- |
| 1 (P0) | Ledger, dates/amounts, explicit confirmation, quick-add, dashboard decisions, reliable scheduler and opt-in reminders, legacy provenance | Correctness, isolation, idempotence, actual browser flows, CI |
| 2 (P1) | Finite installments, variable bills, price history/review, renewal and trial-specific reminders, useful reports | Snapshot accuracy, late/paid separation and actual user-flow checks |
| 3 (P2) | Local CSV/OFX preview and recurrence candidates, explicit import/reconciliation, export and backup | No raw statement upload, no silent duplicate/merge, non-destructive reversal for untouched imports, validated SQLite restore; isolated PostgreSQL 17 recovery rehearsal in Quality CI; deployment-specific restore pending |
| Later (P3) | Family/workspace sharing, advanced FX, PWA/offline features | Real opt-in pilots and security/privacy review first |

Evidence: [Nubank subscription manager](https://nu.com/pt/sala-de-imprensa/consumidores/nubank-lanca-gerenciador-de-assinaturas-para-auxiliar-no-controle-de-cobrancas-recorrentes), [Wallos variable amounts](https://github.com/ellite/Wallos/issues/1141) and [limited-duration plans](https://github.com/ellite/Wallos/discussions/736), [ABECS 3T26](https://abecs.org.br/storage/sector_balances/29/01M72TMP3R1CNKX7RVNZTGRBQG.pdf#page=15). These sources motivate hypotheses, not proof of product demand.

Priorities: security and correctness first; evidence of usefulness before expansion. No AI, automatic external cancellation, or Open Finance until real validation and privacy review.
