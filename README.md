# ThriftZone V2 — Managed Curated Garage Sale & Circular Preloved Marketplace

**ThriftZone V2** adalah platform e-commerce barang *preloved* & *Curated Garage Sale* berbasis **PHP 8.2 + PostgreSQL 15 + Docker** yang menggabungkan **Managed Consignment Warehouse QC (Jalur Cepat vs Jalur Khusus)**, **Adaptive Category-Based Condition Grading & Defect Pinpointing**, **Stiker Segel QR Product Passport**, **Zero-Waste Reused Packaging**, **Komisi Bertingkat (18% / 13% / 9%) & Escrow + Garansi Uji Fungsi 2×24 Jam**, **Eco-Impact Meter**, **Digital Wardrobe (1-Click Re-Thrift)**, **Etalase Profil Anti-Impersonasi**, **Dashboard KPI Startup**, serta **Chat Langsung ke Penjual**.

- **Live Production:** [https://thriftzone.duckdns.org](https://thriftzone.duckdns.org)
- **Panduan Teknis untuk AI Agent / Kontributor:** [AGENTS.md](./AGENTS.md) *(dan [GEMINI.md](./GEMINI.md))*
- **Dokumen Bisnis & Ekonomi:** [Business Plan V2](./docs/business_plan_thriftzone_v2.md) · [Simulasi Aspek Ekonomi](./docs/simulasi_aspek_ekonomi_v2.md)

---

## Fitur Utama

1. **6 Kategori *Garage Sale* Terkurasi (MECE):**
   `Fashion` · `Electronics & PC` · `Home & Living` · `Hobbies & Collectibles` · `Sports & Outdoor` · `Other`
2. **Managed Consignment, Galeri Multi-Foto Slide (1–8 Foto), Jalur QC Terpisah & Adaptive QC Warehouse (`sell.php`, `item.php`, `qc_dashboard.php`, `print_passport.php`, `api/qc_submit.php`):**
   - Seller mengunggah **1 hingga 8 foto produk** (dengan atur urutan, pilih foto sampul utama, dan kompresi otomatis) beserta kalkulator simulasi **komisi bertingkat real-time**, kurir & nomor resi (`PENDING_INBOUND` → `IN_QC` → `LISTED`/`REJECTED`).
   - Halaman produk (`item.php`) menampilkan **galeri slider ala Shopee/Tokopedia** (navigasi panah, *touch swipe*, *thumbnail strip* dengan badge jumlah pin) yang terintegrasi dengan **Defect Pinpointing per slide** (klik daftar cacat otomatis menggeser slider ke foto terkait).
   - **Jalur QC Terpisah:** **Jalur Cepat** (`Fashion`, `Home & Living`, `Other`) vs **Jalur Khusus & Uji Fungsi** (`Electronics & PC`, `Hobbies & Collectibles`, `Sports & Outdoor`), lengkap dengan *pre-flight checklist* uji elektronik (`Tes Nyala / POST`, `Uji Port & Konektor`, `Cek Fisik & Kelengkapan Baut`, `Cek Suhu / Performa / Baterai`) dan kode alasan penolakan terstruktur (`rejection_reason_code`).
   - **Rubrik QC Adaptif per Kategori** (`getQcRubric()`): 4 pilar penilaian (0–25 poin → Grade **S/A/B/C**), *Defect Pinpointing* interaktif pada slide foto mana saja, serta cetak **Stiker Segel QR Product Passport** (`print_passport.php`) yang mengarah langsung ke `/item.php?uid=<asset_uid>`.
3. **Zero-Waste Reused Packaging & Verifikasi QRIS 3 Digit (`checkout.php`, `payment.php`, `admin_orders.php`):**
   - Kemasan bekas inbound Seller otomatis masuk pool gudang (`+1` saat diterima QC) dan dipakai ulang otomatis saat checkout (`Rp0` untuk Buyer) dengan stiker segel QR ThriftZone.
   - Pembayaran QRIS statis dilengkapi **Kode Unik 3 Digit (`Rp1–Rp999`)**, wajib unggah bukti transfer, dan verifikasi *maker–checker* oleh Admin.
4. **Komisi Bertingkat (18% / 13% / 9%), Garansi Uji Fungsi 2×24 Jam, Komplain/Retur & Tarik Saldo (`api/order_action.php`, `api/withdraw.php`):**
   - Skema komisi bertingkat per item: `< Rp300.000` (**18%** platform / **82%** seller), `Rp300.000–Rp1.500.000` (**13%** / **87%**), `> Rp1.500.000` (**9%** / **91%**).
   - Dana ditahan (`ESCROW_HELD`) dilengkapi **Garansi Uji Fungsi 2×24 Jam** sejak pesanan `Shipped`; Buyer dapat mengajukan **Komplain / Retur** (dengan foto bukti) sebelum menekan **Pesanan Selesai**, dan Admin QC dapat memutus **Refund** (barang kembali ke `IN_QC`) atau **Release** (cair ke `users.wallet_balance`).
5. **Eco-Impact Meter & Digital Wardrobe 1-Click Re-Thrift (`wardrobe.php`, `api/rethrift.php`):**
   - Penghematan CO₂ (kg), air (liter), dan Eco Points (`Eco Starter` → `Earth Guardian`) dikreditkan untuk Buyer & Seller.
   - Setiap barang memiliki **Digital Product Passport** (`asset_uid` & `cycle_count`), menampilkan lama kepemilikan & pengingat halus untuk barang `>= 60 hari`, serta dapat dijual ulang dalam 1 klik (`parent_item_id`, `cycle_count + 1`).
6. **Profil Hub, Bagikan Etalase, Dashboard KPI Startup, Pencarian Toko & Chat Penjual (`profile.php`, `search.php`, `chat.php`):**
   - Pengaturan avatar, bio, kota, *auto-fill* alamat checkout & rekening default, tombol **Salin Link Etalase**, tab **Jualan Saya**, serta **Panel Admin** dengan 4 kartu **KPI Startup Live** (*Blended AOV*, *Blended Take Rate*, *QC Rejection Rate*, *Re-Thrift Conversion*).
   - Nama toko/profil dijaga unik di level aplikasi & PostgreSQL (`uq_users_name_normalized`) dengan blokir homoglyph non-Latin dan kata tercadang (`ThriftZone`, `Official`, `Admin`, `Resmi`, dll.).
   - Pencarian terpadu **Barang + Toko/Profil** dan **Chat Langsung** bertaut produk dengan notifikasi *unread* live.

---

## Arsitektur & Infrastruktur

| Komponen | Teknologi |
| :--- | :--- |
| Reverse Proxy & TLS | `nginx:1.27-alpine` (HTTPS Let's Encrypt, HSTS, auth rate-limit, blokir `/uploads/*.php`) |
| Aplikasi Web | `php:8.2-apache` (`pdo_pgsql`, 36 file PHP, batas upload 12 MB, Apache `uploads-security.conf`) |
| Database | `postgres:15-alpine` (**18 tabel relasional**, PDO Prepared Statements, row locking `FOR UPDATE`) |
| CI/CD & Hosting | GitHub Actions (`ci.yml`, `deploy.yml`) → GCP Compute Engine VM via Docker Compose |

---

## Menjalankan & Menguji Secara Lokal (Docker)

Prasyarat: **Docker Desktop** (atau Docker Engine + Compose).

```bash
# 1. Jalankan stack aplikasi + PostgreSQL 15
docker compose up -d --build

# 2. Pastikan migrasi V2 diterapkan (idempoten, aman dijalankan berulang)
docker compose exec -T db sh -c 'psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB"' < db-init/migration_v2_consignment.sql

# 3. Jalankan PHP lint & 161 automated unit/integration tests
docker compose exec app sh -c 'find /var/www/html -name "*.php" -print0 | xargs -0 -n1 php -l && php /var/www/html/tests/test_runner.php'
```

*(Catatan: `docker-compose.yml` produksi memasang sertifikat SSL `/etc/letsencrypt` di layanan `nginx`; untuk uji lokal tanpa SSL, akses kontainer `app` dengan memetakan port lokal seperti `docker run -p 8080:80` atau lihat langkah verifikasi terisolasi di [`AGENTS.md`](./AGENTS.md).)*

---

## Struktur Direktori Ringkas

```text
thriftzone/
├── AGENTS.md                   # Panduan arsitektur & aturan teknis lengkap untuk AI Agent
├── GEMINI.md                   # Pointer instruksi workspace untuk Gemini/Antigravity
├── README.md                   # Dokumen ini
├── Dockerfile & docker-compose.yml
├── .github/workflows/          # ci.yml (lint, PG15 tests, docker build) & deploy.yml (GCP)
├── api/                        # 10 JSON/multipart endpoints (cart, wishlist, items, payment,
│                               #   cancel_order, qc_submit, order_action, withdraw, rethrift, chat)
├── assets/                     # style.css, main.js, logo.png, qris.jpg, sample placeholders
├── config/db.php               # Koneksi singleton PDO PostgreSQL 15
├── db-init/                    # database.sql (V1 base + CI seed) & migration_v2_consignment.sql
├── docs/                       # business_plan_thriftzone_v2.md & simulasi_aspek_ekonomi_v2.md
├── includes/                   # header.php, footer.php, v2_helpers.php
├── nginx/default.conf          # HTTPS reverse proxy, rate-limiting & upload security
├── tests/test_runner.php       # 161 unit & PostgreSQL integration tests
└── *.php                       # Halaman aplikasi (index, category, search, item, sell, profile,
                                #   chat, wardrobe, wishlist, cart, checkout, payment, orders,
                                #   thankyou, qc_dashboard, print_passport, admin_orders, login,
                                #   register, logout)
```
