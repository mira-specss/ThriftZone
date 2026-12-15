# AGENTS.md — ThriftZone V2 AI Engineering & Architecture Guide

This document is the authoritative technical handoff for any AI coding agent (Antigravity, Claude Code, Codex, Cursor, Gemini CLI, Copilot) or engineer working on **ThriftZone V2**. Read this file completely before modifying schema, PHP logic, workflows, or tests.

---

## 1. Project Overview

- **Product:** **ThriftZone V2** — C2C *Managed Consignment & Curated Garage Sale* circular marketplace across **6 MECE categories** (`Fashion`, `Electronics & PC`, `Home & Living`, `Hobbies & Collectibles`, `Sports & Outdoor`, `Other`).
- **Live URL:** `https://thriftzone.duckdns.org`
- **Repository:** `mira-specss/ThriftZone` (`main` branch auto-deploys to GCP VM)
- **Tech Stack:**
  - **Backend:** Pure PHP `8.2` (`php:8.2-apache`, PDO + `pdo_pgsql`, no framework, server-rendered pages + JSON `api/*.php` endpoints)
  - **Database:** PostgreSQL `15` (`postgres:15-alpine`, **18 relational tables**)
  - **Frontend:** Vanilla HTML/CSS (`assets/css/style.css`) + Vanilla JS (`assets/js/main.js`) + Bootstrap Icons CDN
  - **Reverse Proxy & TLS:** `nginx:1.27-alpine` with Let's Encrypt HTTPS, HSTS, auth rate-limiting, `client_max_body_size 35M`
  - **Infra & CI/CD:** GCP Compute Engine VM (`/home/github-actions/thriftzone`) running Docker Compose; GitHub Actions (`.github/workflows/ci.yml` & `.github/workflows/deploy.yml`)
- **Language Convention:** All user-facing UI strings, flash messages, error messages, and documentation are in **Indonesian**.

---

## 2. Critical Rules & Non-Negotiable Invariants

Break any of these and you will break CI, production data, or security:

1. **PostgreSQL 15 Syntax ONLY (NEVER MySQL):**
   - Always connect via `getDB()` from `config/db.php` and use **PDO Prepared Statements** (`?` placeholders; `ATTR_EMULATE_PREPARES => false`).
   - Always double-quote reserved column `"condition"` (never backticks `` `condition` ``).
   - Use `ILIKE` for case-insensitive search, `RETURNING id`, `ON CONFLICT ... DO UPDATE / DO NOTHING`, `FOR UPDATE` row locking, and `COUNT(*) FILTER (WHERE ...)`.
2. **Database Migration Strategy (CI vs. Production):**
   - `db-init/database.sql` runs **ONLY** in CI and on a brand-new empty Docker volume. It is **NEVER** re-executed on production.
   - **DO NOT remove** `budi@example.com`, `siti@example.com`, or the 21 seed items from `db-init/database.sql` — `tests/test_runner.php` depends on them in GitHub Actions CI.
   - **ALL** schema/seed upgrades MUST go into `db-init/migration_v2_consignment.sql` and MUST be **100% idempotent** (`CREATE TABLE IF NOT EXISTS`, `ADD COLUMN IF NOT EXISTS`, `CREATE INDEX IF NOT EXISTS`, `ON CONFLICT`), because `.github/workflows/deploy.yml` executes `migration_v2_consignment.sql` against production on **every push to `main`**.
   - **NEVER** put destructive reset/truncate scripts inside `db-init/` (Docker auto-executes all `*.sql` files in `db-init/` on fresh DB init).
3. **`orders.status` CHECK Constraint:**
   - Allowed values in `db-init/database.sql` are strictly:
     `('Pending Payment', 'Paid', 'Packed', 'Shipped', 'Delivered', 'Cancelled')`.
   - Do **not** insert `'COMPLETED'` or `'VERIFYING'`.
   - Conventions used by the codebase:
     - **Awaiting Admin QRIS verification:** `status = 'Pending Payment' AND payment_proof IS NOT NULL`
     - **Order completed & Escrow settled:** `status = 'Delivered' AND escrow_status = 'RELEASED' AND completed_at IS NOT NULL`
     - **2×24h Functional Test Warranty Dispute:** managed separately via `orders.dispute_status` (`'NONE'`, `'OPEN'`, `'RESOLVED_REFUND'`, `'RESOLVED_RELEASE'`), keeping `orders.status` strictly compliant with its CHECK constraint.
4. **Role-Based Access Control & Privacy:**
   - User roles: `member` (default) and `admin_qc` (production admin account: `admintz@thriftzone.id`).
   - All Admin QC, QR Passport Printing (`print_passport.php`), Order Fulfillment, QRIS Verification, Dispute Resolution, and Seller Withdrawal approval pages/APIs MUST enforce `requireAdminQc($db, $jsonResponse)` from `includes/v2_helpers.php`.
   - **NEVER** print demo credentials on `login.php` or any public page.
   - **NEVER** expose private user columns (`email`, `phone`, `default_address`, `default_postal`, `wallet_balance`, `default_bank_name`, `default_account_number`, `default_account_holder`, `password`) on public views (`profile.php?id=X`, `search.php`, `item.php`).
   - Preserve anti-impersonation store name protection (`validateDisplayName()` + DB index `uq_users_name_normalized`).
5. **Uploads & File Security:**
   - All image uploads go through `handleProductPhotoUpload()` in `includes/v2_helpers.php` (max 10 MB; allowed MIME via `finfo`: `jpg`, `png`, `webp`, `gif`, `avif`; explicitly rejects HEIC/HEIF with an Indonesian guide message).
   - `uploads/` is excluded from SCP deploys in `deploy.yml` (`exclude: "uploads,uploads/**,.git,.git/**"`) and must stay writable by `www-data`.
   - Both `nginx/default.conf` (`location ~* ^/uploads/.*\.php$ { deny all; return 403; }`) and `Dockerfile` (`/etc/apache2/conf-enabled/uploads-security.conf`) block PHP execution inside `uploads/`.
6. **Zero-Waste Reused Packaging Concept:**
   - ThriftZone **does NOT buy new factory boxes/mailers**. It automatically reuses Seller inbound packaging + applies a ThriftZone branding/seal sticker (`Reused Inbound Box + Stiker ThriftZone`, `unit_cost = 0.00`, `is_active = TRUE`).
   - Stock auto-increments `+1` on QC `receive` (`api/qc_submit.php`), auto-decrements `-1` on `checkout.php` (if `stock_qty > 0`), and restores `+1` on `api/cancel_order.php`.
7. **Single Sources of Truth (`includes/v2_helpers.php`):**
   - Do not duplicate category subtypes, QC rubrics, grading thresholds, commission math, eco-levels, or supported withdrawal banks across pages — always import from `includes/v2_helpers.php`.

---

## 3. Database Schema (18 PostgreSQL 15 Tables)

### Core V1 Tables (7 — defined in `db-init/database.sql`, upgraded in `db-init/migration_v2_consignment.sql`)
| Table | Key V2 Additions / Constraints |
| :--- | :--- |
| `users` | `role` (`member`/`admin_qc`), `wallet_balance`, `eco_co2_saved_kg`, `eco_water_saved_liters`, `eco_points`, `eco_level`, `avatar`, `bio`, `phone`, `city`, `default_address`, `default_postal`, `default_bank_name`, `default_account_number`, `default_account_holder`. Unique normalized store-name index: `uq_users_name_normalized` on `lower(regexp_replace(name, '[^[:alnum:]]', '', 'g'))`. |
| `categories` | Curated 6 MECE categories (`id 1..6`): `1=Fashion`, `2=Electronics & PC`, `3=Home & Living`, `4=Hobbies & Collectibles`, `5=Sports & Outdoor`, `6=Other`. |
| `items` | `asset_uid` (UNIQUE, NOT NULL), `parent_item_id` (self-FK for Re-Thrift lineage), `cycle_count` (default `1`), `consignment_status` (`PENDING_INBOUND`, `IN_QC`, `LISTED`, `SOLD`, `REJECTED`), `approved_by`, `approved_at`. Note: `target` defaults to `'Unisex'` and `size` is `NULL` (removed from UI for multi-category Garage Sale UX). |
| `wishlist` | `(user_id, item_id)` unique. |
| `cart_items` | `(user_id, item_id)` unique. Only `LISTED` & unsold items allowed. |
| `orders` | `packaging_id`, `packaging_cost`, `platform_fee_total`, `seller_payout_total`, `escrow_status` (`HELD`, `RELEASED`, `REFUNDED`), `completed_at`, `payment_unique_code` (`0..999`), `payment_proof`, `payment_sender_name`, `payment_submitted_at`, `payment_verified_by`, `payment_verified_at`, `payment_rejection_note`, `shipped_at`, `warranty_expires_at`, `dispute_status` (`NONE`/`OPEN`/`RESOLVED_REFUND`/`RESOLVED_RELEASE`, CHECK `chk_orders_dispute_status`), `dispute_reason`, `dispute_proof`, `dispute_opened_at`, `dispute_resolved_by`, `dispute_resolved_at`, `dispute_resolution_note`. |
| `order_items` | `seller_id`, `commission_rate` (default `18.00`, tiered `18%`/`13%`/`9%` per item price), `commission_amount`, `seller_net_amount`. |

### V2 Consignment, Multi-Photo Gallery, Circular Economy, Payout & Chat Tables (11 — defined in `db-init/migration_v2_consignment.sql`)
| Table | Purpose |
| :--- | :--- |
| `consignment_inbounds` | Inbound shipping tickets from Seller to QC Hub (`courier_name`, `tracking_number`, `inbound_status`: `IN_TRANSIT`/`RECEIVED_AT_HUB`/`QC_DONE`/`RETURNED`, `is_rethrift`, `rejection_reason_code`, `warehouse_notes`). |
| `item_photos` | Ordered multi-photo gallery per item (`item_id`, `photo_path`, `sort_order`; min 1, max 8 via `TZ_MAX_ITEM_PHOTOS`). Slide 0 always stays synced with `items.photo` via `syncItemCoverPhoto()`. |
| `item_qc_gradings` | 4 scores `0..25` (`color_score`, `stitching_score`, `stain_score`, `tag_completeness_score`), PostgreSQL generated `total_score` (`0..100`), `assigned_grade` (`S`/`A`/`B`/`C`), optional `actual_width_cm` & `actual_length_cm` (`NULL` allowed for non-fashion), `qc_summary`. Column semantics map dynamically per category via `getQcRubric()`. |
| `item_defect_pins` | Percentage coordinates (`coord_x`, `coord_y` `0..100`) bound to a specific gallery photo slide (`item_photo_id` FK `ON DELETE CASCADE`, `NULL` defaults to Slide 1), `defect_type`, `severity` (`Minor`/`Moderate`), `description`. |
| `eco_packaging_materials` | Active row: `Reused Inbound Box + Stiker ThriftZone` (`unit_cost = 0.00`, `is_active = TRUE`). Old factory materials kept inactive (`is_active = FALSE`) for FK history. |
| `payout_ledger` | Per-`order_item` escrow & split ledger (`gross_amount`, `commission_rate`, `commission_amount`, `net_payout`, `payout_status`: `ESCROW_HELD`/`SETTLED`/`CANCELLED`). |
| `eco_impact_benchmarks` | Per-category/subtype CO₂ (kg), water (L), and Eco Points rewards (e.g., `Fashion/Outerwear & Denim`: `16.2 kg`, `Electronics & PC/General`: `18.5 kg`). |
| `eco_impact_logs` | Immutable audit log of credited CO₂, water, and Eco Points per `(order_id, item_id, user_id, actor_role)` (`BUYER` & `SELLER`). |
| `digital_wardrobe` | Buyer's acquired items (`owner_id`, `item_id`, `order_id`, `asset_uid`, `wardrobe_status`: `OWNED`/`RETHRIFT_PENDING`/`RETHRIFTED`, `rethrift_item_id`). |
| `seller_withdrawals` | Seller wallet cash-out requests (`amount`, `bank_name`, `account_number`, `account_holder`, `withdrawal_status`: `PENDING`/`PAID`/`REJECTED`, `transfer_reference`, `transfer_proof`, `processed_by`). |
| `messages` | Direct Buyer ↔ Seller chat (`sender_id`, `receiver_id`, optional `item_id`, `body`, `is_read`, `CHECK (sender_id <> receiver_id)`). Indexed by conversation pair & unread receiver. |

---

## 4. End-to-End Business Workflows & State Machines

### A. Managed Consignment, Separate QC Lanes & Adaptive QC
1. Seller submits item + mandatory photo + courier & tracking number on `sell.php` (with real-time tiered commission calculator) → creates `items` (`consignment_status = 'PENDING_INBOUND'`, unique `asset_uid`) + `consignment_inbounds` (`IN_TRANSIT`), redirects to `/profile.php?tab=listings`.
2. Admin QC filters queue by **QC Lane** (`getQcLaneCategoryIds()`): **Jalur Cepat** (`Fashion` 1, `Home & Living` 3, `Other` 6) vs **Jalur Khusus & Uji Fungsi** (`Electronics & PC` 2, `Hobbies & Collectibles` 4, `Sports & Outdoor` 5). Receiving a package (`POST /api/qc_submit.php` `action=receive`) sets `items.consignment_status = 'IN_QC'`, `inbound_status = 'RECEIVED_AT_HUB'`, and increments active `Reused Inbound Box` stock `+1`.
3. Admin QC scores 4 category-adaptive pillars (`getQcRubric($categoryId)`), completes the **Electronics & PC Pre-Flight Checklist** (`Tes Nyala / POST`, `Uji Port & Konektor`, `Cek Fisik & Kelengkapan Baut`, `Cek Suhu / Performa / Baterai` — merged into `qc_summary` via `buildQcSummaryWithChecklist()`), optionally enters cm dimensions, places interactive Defect Pins, and submits `action=approve` → calculates `assigned_grade` (`S>=90`, `A>=75`, `B>=60`, `C<60`), publishes `items.consignment_status = 'LISTED'`, sets `inbound_status = 'QC_DONE'`, and finalizes Re-Thrift source `digital_wardrobe.wardrobe_status = 'RETHRIFTED'`. Admin can print a scannable QR seal sticker via `print_passport.php?item_id=<id>` linking to `/item.php?uid=<asset_uid>`.
4. Alternatively, `action=reject` requires a valid structured `rejection_reason_code` (`getRejectionReasons()`: `DAMAGED_FUNCTION`, `COUNTERFEIT_SUSPECT`, `SEVERE_DEFECT`, `INCOMPLETE_PARTS`, `MISMATCH_DESCRIPTION`, `OTHER`) + `warehouse_notes`, sets `consignment_status = 'REJECTED'` and `inbound_status = 'RETURNED'`.
5. Public catalog pages (`index.php`, `category.php`, `search.php`, `api/items.php`, public `profile.php?id=X`) **ONLY** display items where `consignment_status = 'LISTED'` (and `item.php` supports both `?id=` and `?uid=<asset_uid>` via `findItemByIdOrUid()`, allowing `LISTED`/`SOLD` publicly or non-`LISTED` preview exclusively for Seller or `admin_qc`).

### B. Checkout, Tiered Commission (18% / 13% / 9%), Static QRIS, 2×24h Warranty Dispute & Escrow Payout
1. `checkout.php` auto-fills Buyer's shipping info from profile defaults, attaches active `Reused Inbound Box` (`Rp0`, decrements stock `-1`), generates a 3-digit unique code (`generatePaymentUniqueCode()`), computes **tiered platform commission per item** (`calculateCommissionSplit()`):
   - `< Rp300.000`: **18%** platform / **82%** seller
   - `Rp300.000 – Rp1.500.000` (inclusive): **13%** platform / **87%** seller
   - `> Rp1.500.000`: **9%** platform / **91%** seller
   Locks items (`FOR UPDATE OF i`), creates `orders` (`status = 'Pending Payment'`, `escrow_status = 'HELD'`), `order_items` (actual per-item `commission_rate`, `commission_amount`, `seller_net_amount`), `payout_ledger` (`ESCROW_HELD`), and marks items `SOLD`.
2. `payment.php` displays official static QRIS (`/assets/img/qris.jpg`, GoPay Merchant **THRIFTZONE**, `NMID: ID1026592038743`) with the exact unique total highlighted. Buyer submits sender name + transfer screenshot to `POST /api/payment.php` (saved as `uploads/pay_*.ext`); order stays `Pending Payment` until Admin verifies.
3. Admin verifies in `admin_orders.php` (`POST /api/order_action.php` `action=verify_payment`): `approve` (`Paid`) or `reject` (clears proof + stores `payment_rejection_note`).
4. Admin fulfills order (`action=advance_status`): `Paid` → `Packed` → `Shipped`. Moving to `Shipped` automatically sets `shipped_at = NOW()` and `warranty_expires_at = NOW() + INTERVAL '48 hours'` (**Garansi Uji Fungsi 2×24 Jam**).
5. **Dispute / Return Claim (`action=open_dispute` & `action=resolve_dispute`):**
   - While `orders.status = 'Shipped'` and `dispute_status = 'NONE'`, Buyer can submit `action=open_dispute` (multipart form with `dispute_reason` + optional `dispute_proof` uploaded via `handleProductPhotoUpload()` with `dispute_` prefix) → sets `dispute_status = 'OPEN'` while keeping `escrow_status = 'HELD'` and blocking `action=complete`.
   - Admin QC resolves in `admin_orders.php?tab=disputes` (`action=resolve_dispute`):
     - `refund`: atomically sets `orders.status = 'Cancelled'`, `escrow_status = 'REFUNDED'`, `dispute_status = 'RESOLVED_REFUND'`, `payout_ledger = 'CANCELLED'`, and returns items to `consignment_status = 'IN_QC'` for re-inspection.
     - `release`: sets `dispute_status = 'RESOLVED_RELEASE'` and executes shared `settleOrderCompletion()` to settle escrow, credit Seller wallet & Eco-Impact, and populate Buyer's `digital_wardrobe`.
6. Buyer clicks **Pesanan Selesai** on `orders.php` (`POST /api/order_action.php` `action=complete`, blocked if `dispute_status = 'OPEN'`): executes shared `settleOrderCompletion()` atomically (sets `Delivered`, `escrow_status = 'RELEASED'`, `completed_at = NOW()`, settles `payout_ledger`, credits tiered `net_payout` to Seller's `wallet_balance`, credits Eco-Impact to Buyer & Seller, inserts Buyer's `digital_wardrobe`).
7. Seller withdraws wallet balance on `wardrobe.php` (`POST /api/withdraw.php` `action=request`, min `Rp10.000`, auto-filled from profile default bank) → row-locks user (`FOR UPDATE`), deducts `wallet_balance` immediately, inserts `seller_withdrawals` (`PENDING`). Admin marks `PAID` or `REJECTED` (atomically refunds `wallet_balance`).

### C. Digital Wardrobe, 60-Day Reminder & 1-Click Re-Thrift
- On `wardrobe.php`, each `OWNED` card displays ownership duration (`getWardrobeOwnershipDays()`) and shows a gentle reminder badge (*"Sudah jarang dipakai? Putar kembali dengan 1-Click Re-Thrift!"*) when owned `>= 60` days.
- Clicking **1-Click Re-Thrift** (`POST /api/rethrift.php`) clones photo/title/category/description into a new `items` row (`parent_item_id = source.id`, `cycle_count = source.cycle_count + 1`, lineage `asset_uid`, `consignment_status = 'PENDING_INBOUND'`), creates `consignment_inbounds` (`is_rethrift = TRUE`), and sets `digital_wardrobe.wardrobe_status = 'RETHRIFT_PENDING'`.

### D. Profile Hub, Startup KPI Dashboard, Shareable Storefront, Unified Search & Direct Chat
- `profile.php` serves two modes:
  - **Personal Hub (`/profile.php`):** tabs `listings` (*Jualan Saya* + **Salin Link Etalase** button + rejection reason labels), `admin` (*Panel Admin QC & Order* for `admin_qc` with 4 live PostgreSQL 15 Startup KPIs from `getStartupAdminKpis()`: **Blended AOV**, **Blended Take Rate (%)**, **QC Rejection Rate (%)**, **Re-Thrift Conversion (%)**), and `settings`.
  - **Public Seller Storefront (`/profile.php?id=X` or own preview `&view=public`):** public bio/avatar/Eco-Level/stats + `LISTED` items + **Chat Penjual** & **Salin Link Etalase** buttons.
- `search.php` searches both **Seller Stores/Profiles** (`users.name`, `city`, `bio`) and **`LISTED` Items** (`title`, `description`, `subtype`, `asset_uid`, `category_name`, `seller_name`) with `Semua / Barang / Toko & Profil` tabs.
- `chat.php` + `api/chat.php` provide direct Buyer ↔ Seller messaging with optional attached `item_id` card, quick-question chips, 4-second polling, read receipts (`is_read`), and live unread badge in `includes/header.php`.

---

## 5. Complete Repository & File Map

### Pages (Root `*.php`)
- `index.php` — Landing page showing randomized grid of up to 12 recent `LISTED` items with QC Grade & Cycle badges.
- `category.php` — Category browsing with JS filter drawer (MECE Subtype, QC Grade S/A/B/C, Condition, Sort) powered by `api/items.php`.
- `search.php` — Unified search for `LISTED` items and public Seller Storefronts.
- `item.php` — Product detail (supports `?id=` and `?uid=<asset_uid>`): Shopee/Tokopedia-style multi-photo slider (1–8 photos, arrows, swipe, keyboard, thumbnail strip with pin count badges), per-slide interactive Defect Pinpointing overlay + auto-slide legend, category-adaptive Official QC Grading card, Digital Product Passport, 2×24h warranty notice, clickable Seller profile pill, **Chat Penjual / Tanya Kondisi**, Eco-Impact preview, Cart/Wishlist actions.
- `sell.php` — Managed Consignment submission form (multi-photo gallery uploader 1–8 photos with reorder/cover picker & Canvas compression, 6 MECE categories, real-time tiered commission calculator, courier & tracking); redirects to `/profile.php?tab=listings`.
- `profile.php` — Personal Profile Hub (`listings` + share button, `admin` + 4 live Startup KPIs, `settings`) & Public Seller Storefront (`?id=X` + share button).
- `chat.php` — 2-column Buyer ↔ Seller direct chat inbox (`?to=<uid>&item_id=<iid>`).
- `wardrobe.php` — Eco-Impact Meter, Seller Wallet + Withdraw modal, Digital Wardrobe (with ownership days & `>= 60` days Re-Thrift reminder) + 1-Click Re-Thrift modal, Eco & Payout history.
- `wishlist.php`, `cart.php`, `checkout.php`, `payment.php`, `thankyou.php`, `orders.php` — Full Buyer purchase, 2×24h warranty dispute modal, & fulfillment lifecycle.
- `qc_dashboard.php` — Admin QC Warehouse workspace (`admin_qc` only): Fast vs Special QC lane filter tabs, receive inbound, category-adaptive grading, Electronics pre-flight test checklist, multi-slide click-to-pin Defect Pinpointing + gallery manager (add up to 8 photos, set cover, delete), approve/reject (with structured `rejection_reason_code`), print QR sticker shortcut.
- `print_passport.php` — Printable QR Product Passport seal sticker (`admin_qc` only, `@media print` 100×60mm label, pure client-side ISO/IEC 18004 SVG QR Code pointing to `/item.php?uid=<asset_uid>`).
- `admin_orders.php` — Admin Order, QRIS Verification, Fulfillment, 2×24h Warranty Dispute Resolution (`tab=disputes`), QR sticker print shortcuts & Seller Withdrawal workspace (`admin_qc` only).
- `login.php`, `register.php`, `logout.php` — Authentication (bcrypt `password_verify`, show/hide password toggle, unique anti-impersonation store names on register; `admin_qc` redirects to `/profile.php?tab=admin`).
- `generate_placeholders.php` — One-off CLI utility for sample placeholder SVG/images.

### JSON API Endpoints (`api/*.php`)
| Endpoint | Auth | Methods / Actions |
| :--- | :--- | :--- |
| `api/items.php` | Public | `GET` (`category_id`, `subtype`, `condition`, `grade`, `sort`) — returns `LISTED` items. |
| `api/cart.php` | Logged-in | `POST` (`add`, `remove`) — blocks non-`LISTED` or sold items. |
| `api/wishlist.php` | Logged-in | `POST` (`toggle`, `remove`). |
| `api/payment.php` | Logged-in | `POST` (multipart) — uploads QRIS transfer proof (`payment_proof`, `payment_sender_name`). |
| `api/cancel_order.php` | Logged-in | `POST` — cancels `Pending Payment` order, restores item `LISTED`, `Reused Box` stock `+1`, `REFUNDED` escrow, `CANCELLED` ledger. |
| `api/qc_submit.php` | `admin_qc` | `POST` — `receive`, `approve`, `reject`, `set_cover_photo`, `delete_photo` (JSON), and `upload_photo`, `add_photo` (multipart). |
| `api/order_action.php` | Logged-in / `admin_qc` | `POST` — `verify_payment` (admin), `advance_status` (admin; sets 48h warranty on `Shipped`), `complete` (buyer; blocked while dispute `OPEN`), `open_dispute` (buyer multipart), `resolve_dispute` (admin: `refund` or `release`). |
| `api/withdraw.php` | Logged-in / `admin_qc` | `POST` — `request` (seller), `approve` (admin multipart), `reject` (admin JSON). |
| `api/rethrift.php` | Logged-in | `POST` — clones `OWNED` wardrobe item into new `PENDING_INBOUND` cycle. |
| `api/chat.php` | Logged-in | `GET` (`conversations`, `messages`), `POST` (`send`). |

### Shared Core, Assets, Infra & Docs
- `config/db.php` — Singleton PDO PostgreSQL connection (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`).
- `includes/v2_helpers.php` — Core business logic & single source of truth (grading, adaptive QC rubrics & Electronics pre-flight checklist, QC lanes `getQcLaneCategoryIds()`/`getQcLaneMeta()`, structured rejection reasons `getRejectionReasons()`, tiered commission `getCommissionTiers()`/`getCommissionRateForPrice()`/`calculateCommissionSplit()`, shared `settleOrderCompletion()`, `findItemByIdOrUid()`, `getWardrobeOwnershipDays()`, `getStartupAdminKpis()`, eco benchmarks/levels, `getCurrentUser`, `requireAdminQc`, `validateDisplayName`, `handleProductPhotoUpload`, `generateAssetUid`, `generatePaymentUniqueCode`, `getSupportedWithdrawalBanks`, `getUnreadMessageCount`).
- `includes/header.php` & `includes/footer.php` — Streamlined navbar (`+ Jual`, `Chat`, `Wishlist`, `Keranjang`, `Avatar Profil ▾` dropdown with Admin Workspace shortcuts), dynamic 6-category bar & footer.
- `assets/css/style.css`, `assets/js/main.js` (toasts, cart/wishlist, `window.calculateTieredCommission()`, `window.bindSellCommissionCalculator()`, `.copy-store-link-btn`, client-side Canvas image optimizer `window.optimizeImageFile()`, `.complete-order-btn`, `.password-toggle-btn`), `assets/img/qris.jpg`, `assets/img/logo.png`.
- `Dockerfile`, `docker-compose.yml`, `nginx/default.conf`, `.github/workflows/ci.yml`, `.github/workflows/deploy.yml`, `scripts/backup_to_gcs.sh`.
- `tests/test_runner.php` — Automated unit & PostgreSQL integration suite (**161 assertions**; DB tests execute inside a rolled-back transaction).
- `docs/business_plan_thriftzone_v2.md` & `docs/simulasi_aspek_ekonomi_v2.md` — Stage 3 Business Plan & Economic Simulation documentation.

---

## 6. Local Verification & Testing Commands

CI runs on Ubuntu (`ci.yml`), while local development is often on **Windows PowerShell 5.1** (note: use `;` instead of `&&` in PowerShell 5.1) with Docker Desktop:

```powershell
# 1. Start isolated PostgreSQL 15 + build app image
docker network create tz-test-net
docker run -d --name tz-test-db --network tz-test-net -e POSTGRES_USER=thrift_user -e POSTGRES_PASSWORD=test_pass -e POSTGRES_DB=thriftzone_db postgres:15-alpine
docker build -t tz-test-app .

# 2. Load base schema + verify migration idempotency (run twice!)
Get-Content -Raw db-init\database.sql | docker exec -i tz-test-db psql -v ON_ERROR_STOP=1 -U thrift_user -d thriftzone_db
Get-Content -Raw db-init\migration_v2_consignment.sql | docker exec -i tz-test-db psql -v ON_ERROR_STOP=1 -U thrift_user -d thriftzone_db
Get-Content -Raw db-init\migration_v2_consignment.sql | docker exec -i tz-test-db psql -v ON_ERROR_STOP=1 -U thrift_user -d thriftzone_db

# 3. Run PHP syntax lint & 161 automated unit/integration tests
docker run --rm --network tz-test-net -e DB_HOST=tz-test-db -e DB_PORT=5432 -e DB_NAME=thriftzone_db -e DB_USER=thrift_user -e DB_PASS=test_pass tz-test-app sh -c 'find /var/www/html -name "*.php" -print0 | xargs -0 -n1 php -l && php /var/www/html/tests/test_runner.php'

# 4. Verify JS syntax (requires Node)
node --check assets\js\main.js

# 5. Cleanup temporary containers
docker rm -f tz-test-db; docker network rm tz-test-net; docker rmi tz-test-app
```

### Checklist Before Finishing Any Change
1. All modified `.php` files pass `php -l` with 0 errors and `.js` passes `node --check`.
2. Any SQL change in `db-init/migration_v2_consignment.sql` succeeds when executed **twice consecutively** against PostgreSQL 15.
3. `php tests/test_runner.php` passes with `0 Failed` (add new assertions for any new business rule or schema column).
4. Never commit temporary test scripts, local uploads, or hardcoded secrets.
