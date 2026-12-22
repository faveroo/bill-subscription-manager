# Vencilo — engineering and product rules

Vencilo is a privacy-focused planner for recurring commitments, not a bank or a payment processor.

## Work organization
- Use one branch per cohesive workstream; keep focused commits. The sprint lead owns integration and final acceptance.
- Before writing, align data/route contracts with dependent agents. Share blockers directly, review one another's changes, record actual tests in the sprint log.
- Do not merge until tests pass and the reviewed integrated tree matches the proposed changes.
- Never deploy to a real environment or access real financial records as part of development unless explicitly authorized.

## Non-negotiable correctness and security
- Authentication and tenant isolation on every resource, mutation, job, export and notification. Use server-side authorization; do not rely on UI.
- Planned, paid-confirmed, late/unconfirmed and cancelled are different concepts. Time passing never establishes external payment, and recording cancellation never cancels a third-party contract.
- Monetary calculations use integer cents or exact decimal arithmetic; do not silently total unlike currencies.
- Anchor recurrence to explicit civil dates. Re-running a job must not duplicate occurrences or notifications. Preserve history, including legacy unverified events.
- Keep database migrations additive where possible; document backups and rollback limitations. Use SQLite synthetic data for tests and validate PostgreSQL/Docker before production claims.
- Never request banking credentials, payment card numbers, PINs or supplier login passwords. Do not retain raw bank statements or transmit them to third-party services.
- Do not skip tests to improve speed. State unverified scenarios honestly.
- Keep DESIGN.md consistent; keyboard, focus, accessible labels, responsive screens, clear financial labels and no color-only status indicators.

## Definition of done
A focused commit, peer review, reproducible tests and security checks, a working application path, a verified build, and a clear record of limitations. Prefer a small correct version over a feature-rich inaccurate one.
