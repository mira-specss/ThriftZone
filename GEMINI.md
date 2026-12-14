# GEMINI.md — ThriftZone V2 Workspace Instructions

Read [`AGENTS.md`](./AGENTS.md) in full before making any code, database, or infrastructure changes. It is the canonical architecture and handoff manual for this repository.

## Quick Guardrails
- **Stack:** PHP 8.2 + PostgreSQL 15 (`pdo_pgsql` via `config/db.php`) + Nginx 1.27 + Docker Compose (NOT MySQL/XAMPP).
- **PostgreSQL 15 rules:** Double-quote `"condition"`, use `ILIKE`, `RETURNING`, `ON CONFLICT`, `FOR UPDATE`, and `?` PDO parameter binding.
- **Migrations:** Put all schema changes in `db-init/migration_v2_consignment.sql` and keep them 100% idempotent (auto-executed on every `main` deploy by `.github/workflows/deploy.yml`). Never remove CI seed users/items from `db-init/database.sql`.
- **`orders.status` constraint:** Strictly `('Pending Payment','Paid','Packed','Shipped','Delivered','Cancelled')`.
- **Single source of truth:** Reuse helpers in `includes/v2_helpers.php` (6 MECE categories, adaptive QC rubrics `getQcRubric()`, `validateDisplayName()`, `handleProductPhotoUpload()`, `requireAdminQc()`).
- **UI language:** Indonesian for all user-facing strings; never display demo credentials on `login.php` or leak private user columns on public views.
- **Verification:** Run `php -l` on all PHP files, test double-run migration idempotency on PostgreSQL 15, and ensure `php tests/test_runner.php` passes with 0 failures.
