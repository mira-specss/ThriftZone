BEGIN;

-- ============================================================================
-- BAGIAN A: ALTER TABEL EKSISTING THRIFTZONE
-- ============================================================================

-- 1. Upgrade tabel users: Role (member / admin_qc), Saldo Seller, Eco-Impact Meter, & Profil Pengguna
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS role VARCHAR(20) NOT NULL DEFAULT 'member'
        CHECK (role IN ('member', 'admin_qc')),
    ADD COLUMN IF NOT EXISTS wallet_balance NUMERIC(12, 2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS eco_co2_saved_kg NUMERIC(10, 2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS eco_water_saved_liters NUMERIC(12, 2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS eco_points INT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS eco_level VARCHAR(30) NOT NULL DEFAULT 'Eco Starter',
    ADD COLUMN IF NOT EXISTS avatar VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS bio TEXT NULL,
    ADD COLUMN IF NOT EXISTS phone VARCHAR(25) NULL,
    ADD COLUMN IF NOT EXISTS city VARCHAR(80) NULL,
    ADD COLUMN IF NOT EXISTS default_address TEXT NULL,
    ADD COLUMN IF NOT EXISTS default_postal VARCHAR(10) NULL,
    ADD COLUMN IF NOT EXISTS default_bank_name VARCHAR(60) NULL,
    ADD COLUMN IF NOT EXISTS default_account_number VARCHAR(60) NULL,
    ADD COLUMN IF NOT EXISTS default_account_holder VARCHAR(100) NULL;

-- 2. Upgrade tabel items: Alur Managed Consignment & Product Passport (Re-Thrift)
ALTER TABLE items
    ADD COLUMN IF NOT EXISTS asset_uid VARCHAR(32) UNIQUE,
    ADD COLUMN IF NOT EXISTS parent_item_id INT NULL REFERENCES items(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS cycle_count INT NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS consignment_status VARCHAR(25) NOT NULL DEFAULT 'LISTED'
        CHECK (consignment_status IN ('PENDING_INBOUND', 'IN_QC', 'LISTED', 'SOLD', 'REJECTED')),
    ADD COLUMN IF NOT EXISTS approved_by INT NULL REFERENCES users(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS approved_at TIMESTAMP NULL;

-- Isi otomatis asset_uid unik untuk data barang lama yang sudah ada di database
UPDATE items
SET asset_uid = 'TZ-' || TO_CHAR(COALESCE(created_at, NOW()), 'YYYY') || '-' || LPAD(id::TEXT, 6, '0')
WHERE asset_uid IS NULL;

ALTER TABLE items
    ALTER COLUMN asset_uid SET NOT NULL;

CREATE INDEX IF NOT EXISTS idx_items_asset_uid ON items(asset_uid);
CREATE INDEX IF NOT EXISTS idx_items_consignment_status ON items(consignment_status);

-- ============================================================================
-- BAGIAN B: TABEL BARU UNTUK LOGISTIK, INOVASI, & FINANSIAL
-- ============================================================================

-- 3. Tiket Pengiriman Inbound dari Seller ke Gudang ThriftZone
CREATE TABLE IF NOT EXISTS consignment_inbounds (
    id SERIAL PRIMARY KEY,
    item_id INT NOT NULL UNIQUE REFERENCES items(id) ON DELETE CASCADE,
    seller_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    courier_name VARCHAR(60) NOT NULL,
    tracking_number VARCHAR(100) NOT NULL,
    inbound_status VARCHAR(25) NOT NULL DEFAULT 'IN_TRANSIT'
        CHECK (inbound_status IN ('IN_TRANSIT', 'RECEIVED_AT_HUB', 'QC_DONE', 'RETURNED')),
    is_rethrift BOOLEAN NOT NULL DEFAULT FALSE,
    received_at TIMESTAMP NULL,
    warehouse_notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 4. Inovasi 1A: Official Condition Grading (Rule-Based Scoring & Pengukuran Aktual Opsional)
CREATE TABLE IF NOT EXISTS item_qc_gradings (
    id SERIAL PRIMARY KEY,
    item_id INT NOT NULL UNIQUE REFERENCES items(id) ON DELETE CASCADE,
    qc_by INT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    color_score INT NOT NULL CHECK (color_score BETWEEN 0 AND 25),
    stitching_score INT NOT NULL CHECK (stitching_score BETWEEN 0 AND 25),
    stain_score INT NOT NULL CHECK (stain_score BETWEEN 0 AND 25),
    tag_completeness_score INT NOT NULL CHECK (tag_completeness_score BETWEEN 0 AND 25),
    total_score INT GENERATED ALWAYS AS (
        color_score + stitching_score + stain_score + tag_completeness_score
    ) STORED,
    assigned_grade CHAR(1) NOT NULL CHECK (assigned_grade IN ('S', 'A', 'B', 'C')),
    actual_width_cm NUMERIC(5, 1) NULL,
    actual_length_cm NUMERIC(5, 1) NULL,
    qc_summary TEXT NULL,
    graded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE item_qc_gradings
    ALTER COLUMN actual_width_cm DROP NOT NULL,
    ALTER COLUMN actual_length_cm DROP NOT NULL;

-- 5. Inovasi 1B: Defect Pinpointing (Koordinat Persentase x, y pada Foto Produk)
CREATE TABLE IF NOT EXISTS item_defect_pins (
    id SERIAL PRIMARY KEY,
    item_id INT NOT NULL REFERENCES items(id) ON DELETE CASCADE,
    coord_x NUMERIC(5, 2) NOT NULL CHECK (coord_x BETWEEN 0 AND 100),
    coord_y NUMERIC(5, 2) NOT NULL CHECK (coord_y BETWEEN 0 AND 100),
    defect_type VARCHAR(50) NOT NULL,
    severity VARCHAR(20) NOT NULL DEFAULT 'Minor'
        CHECK (severity IN ('Minor', 'Moderate')),
    description VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_defect_pins_item ON item_defect_pins(item_id);

-- 6. Operasional Gudang: Stok & Biaya Eco-Packaging
CREATE TABLE IF NOT EXISTS eco_packaging_materials (
    id SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    material_type VARCHAR(60) NOT NULL,
    unit_cost NUMERIC(10, 2) NOT NULL,
    stock_qty INT NOT NULL DEFAULT 0 CHECK (stock_qty >= 0),
    co2_footprint_kg NUMERIC(6, 3) NOT NULL DEFAULT 0.020,
    is_active BOOLEAN NOT NULL DEFAULT TRUE
);

-- 7. Upgrade tabel orders & order_items untuk Escrow, Eco-Packaging, & Komisi
ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS packaging_id INT NULL REFERENCES eco_packaging_materials(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS packaging_cost NUMERIC(10, 2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS platform_fee_total NUMERIC(12, 2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS seller_payout_total NUMERIC(12, 2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS escrow_status VARCHAR(20) NOT NULL DEFAULT 'HELD'
        CHECK (escrow_status IN ('HELD', 'RELEASED', 'REFUNDED')),
    ADD COLUMN IF NOT EXISTS completed_at TIMESTAMP NULL,
    ADD COLUMN IF NOT EXISTS payment_unique_code INT NOT NULL DEFAULT 0
        CHECK (payment_unique_code BETWEEN 0 AND 999),
    ADD COLUMN IF NOT EXISTS payment_proof VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS payment_sender_name VARCHAR(100) NULL,
    ADD COLUMN IF NOT EXISTS payment_submitted_at TIMESTAMP NULL,
    ADD COLUMN IF NOT EXISTS payment_verified_by INT NULL REFERENCES users(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS payment_verified_at TIMESTAMP NULL,
    ADD COLUMN IF NOT EXISTS payment_rejection_note TEXT NULL;

ALTER TABLE order_items
    ADD COLUMN IF NOT EXISTS seller_id INT NULL REFERENCES users(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS commission_rate NUMERIC(5, 2) NOT NULL DEFAULT 20.00,
    ADD COLUMN IF NOT EXISTS commission_amount NUMERIC(12, 2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS seller_net_amount NUMERIC(12, 2) NOT NULL DEFAULT 0.00;

-- 8. Buku Besar Pembagian Dana (Escrow & Split Payout Ledger)
CREATE TABLE IF NOT EXISTS payout_ledger (
    id SERIAL PRIMARY KEY,
    order_id INT NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
    order_item_id INT NOT NULL UNIQUE REFERENCES order_items(id) ON DELETE CASCADE,
    seller_id INT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    gross_amount NUMERIC(12, 2) NOT NULL,
    commission_rate NUMERIC(5, 2) NOT NULL,
    commission_amount NUMERIC(12, 2) NOT NULL,
    net_payout NUMERIC(12, 2) NOT NULL,
    payout_status VARCHAR(20) NOT NULL DEFAULT 'ESCROW_HELD'
        CHECK (payout_status IN ('ESCROW_HELD', 'SETTLED', 'CANCELLED')),
    settled_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 9. Inovasi 2A: Referensi Dampak Lingkungan per Kategori / Subtipe
CREATE TABLE IF NOT EXISTS eco_impact_benchmarks (
    id SERIAL PRIMARY KEY,
    category_id INT NOT NULL REFERENCES categories(id) ON DELETE CASCADE,
    subtype VARCHAR(80) NOT NULL DEFAULT 'General',
    co2_saved_kg NUMERIC(6, 2) NOT NULL,
    water_saved_liters NUMERIC(8, 2) NOT NULL,
    eco_points_reward INT NOT NULL DEFAULT 50,
    UNIQUE (category_id, subtype)
);

-- 10. Inovasi 2B: Log Akumulasi Eco-Impact Buyer & Seller
CREATE TABLE IF NOT EXISTS eco_impact_logs (
    id SERIAL PRIMARY KEY,
    order_id INT NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
    item_id INT NOT NULL REFERENCES items(id) ON DELETE CASCADE,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    actor_role VARCHAR(10) NOT NULL CHECK (actor_role IN ('BUYER', 'SELLER')),
    co2_saved_kg NUMERIC(6, 2) NOT NULL,
    water_saved_liters NUMERIC(8, 2) NOT NULL,
    points_earned INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (order_id, item_id, user_id, actor_role)
);

-- 11. Inovasi 3: Digital Wardrobe (Menyimpan Barang Milik Buyer untuk 1-Click Re-Thrift)
CREATE TABLE IF NOT EXISTS digital_wardrobe (
    id SERIAL PRIMARY KEY,
    owner_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    item_id INT NOT NULL REFERENCES items(id) ON DELETE CASCADE,
    order_id INT NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
    asset_uid VARCHAR(32) NOT NULL,
    wardrobe_status VARCHAR(25) NOT NULL DEFAULT 'OWNED'
        CHECK (wardrobe_status IN ('OWNED', 'RETHRIFT_PENDING', 'RETHRIFTED')),
    rethrift_item_id INT NULL REFERENCES items(id) ON DELETE SET NULL,
    acquired_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (owner_id, item_id)
);

-- 12. Pencairan Dana Seller (Withdraw Wallet ke Rekening Bank / E-Wallet)
CREATE TABLE IF NOT EXISTS seller_withdrawals (
    id SERIAL PRIMARY KEY,
    seller_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    amount NUMERIC(12, 2) NOT NULL CHECK (amount > 0),
    bank_name VARCHAR(60) NOT NULL,
    account_number VARCHAR(60) NOT NULL,
    account_holder VARCHAR(100) NOT NULL,
    withdrawal_status VARCHAR(20) NOT NULL DEFAULT 'PENDING'
        CHECK (withdrawal_status IN ('PENDING', 'PAID', 'REJECTED')),
    transfer_reference VARCHAR(120) NULL,
    transfer_proof VARCHAR(255) NULL,
    admin_notes TEXT NULL,
    processed_by INT NULL REFERENCES users(id) ON DELETE SET NULL,
    processed_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_seller_withdrawals_seller ON seller_withdrawals(seller_id);
CREATE INDEX IF NOT EXISTS idx_seller_withdrawals_status ON seller_withdrawals(withdrawal_status);

-- 13. Pesan / Chat Langsung antara Pembeli dan Penjual
CREATE TABLE IF NOT EXISTS messages (
    id SERIAL PRIMARY KEY,
    sender_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    receiver_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    item_id INT NULL REFERENCES items(id) ON DELETE SET NULL,
    body TEXT NOT NULL,
    is_read BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (sender_id <> receiver_id)
);

CREATE INDEX IF NOT EXISTS idx_messages_pair
    ON messages(LEAST(sender_id, receiver_id), GREATEST(sender_id, receiver_id), created_at);
CREATE INDEX IF NOT EXISTS idx_messages_unread
    ON messages(receiver_id, is_read) WHERE is_read = FALSE;

-- ============================================================================
-- BAGIAN C: KURASI KATEGORI MECE, REUSED PACKAGING & ECO-IMPACT BENCHMARKS
-- ============================================================================

-- Kurasi 6 kategori preloved bebas redundansi (idempoten untuk DB baru & produksi)
INSERT INTO categories (id, name, icon) VALUES
    (1, 'Fashion',              'bi-bag-heart'),
    (2, 'Electronics & PC',     'bi-cpu'),
    (3, 'Home & Living',        'bi-house-heart'),
    (4, 'Hobbies & Collectibles','bi-stars'),
    (5, 'Sports & Outdoor',     'bi-bicycle'),
    (6, 'Other',                'bi-grid')
ON CONFLICT (id) DO UPDATE SET
    name = EXCLUDED.name,
    icon = EXCLUDED.icon;

SELECT setval(
    pg_get_serial_sequence('categories', 'id'),
    (SELECT COALESCE(MAX(id), 1) FROM categories)
);

INSERT INTO eco_packaging_materials (name, material_type, unit_cost, stock_qty, co2_footprint_kg, is_active)
VALUES (
    'Reused Inbound Box + Stiker ThriftZone',
    'Kardus Bekas Layak Pakai + Stiker Segel ThriftZone',
    0.00,
    120,
    0.005,
    TRUE
)
ON CONFLICT (name) DO UPDATE SET
    material_type    = EXCLUDED.material_type,
    unit_cost        = EXCLUDED.unit_cost,
    co2_footprint_kg = EXCLUDED.co2_footprint_kg,
    is_active        = TRUE;

UPDATE eco_packaging_materials
SET is_active = FALSE
WHERE name IN (
    'Cassava Bio-Bag (Medium)',
    'Recycled Kraft Mailer (Large)',
    'Honeycomb Kraft Box + Paper Tape'
);

-- Seed & perbarui benchmark dampak lingkungan berdasarkan 6 kategori MECE ThriftZone
INSERT INTO eco_impact_benchmarks (category_id, subtype, co2_saved_kg, water_saved_liters, eco_points_reward)
SELECT id, 'General', 8.50, 2700.00, 85 FROM categories WHERE name = 'Fashion'
ON CONFLICT (category_id, subtype) DO UPDATE SET
    co2_saved_kg       = EXCLUDED.co2_saved_kg,
    water_saved_liters = EXCLUDED.water_saved_liters,
    eco_points_reward  = EXCLUDED.eco_points_reward;

INSERT INTO eco_impact_benchmarks (category_id, subtype, co2_saved_kg, water_saved_liters, eco_points_reward)
SELECT id, 'Outerwear & Denim', 16.20, 6800.00, 150 FROM categories WHERE name = 'Fashion'
ON CONFLICT (category_id, subtype) DO UPDATE SET
    co2_saved_kg       = EXCLUDED.co2_saved_kg,
    water_saved_liters = EXCLUDED.water_saved_liters,
    eco_points_reward  = EXCLUDED.eco_points_reward;

INSERT INTO eco_impact_benchmarks (category_id, subtype, co2_saved_kg, water_saved_liters, eco_points_reward)
SELECT id, 'General', 18.50, 1200.00, 160 FROM categories WHERE name = 'Electronics & PC'
ON CONFLICT (category_id, subtype) DO UPDATE SET
    co2_saved_kg       = EXCLUDED.co2_saved_kg,
    water_saved_liters = EXCLUDED.water_saved_liters,
    eco_points_reward  = EXCLUDED.eco_points_reward;

INSERT INTO eco_impact_benchmarks (category_id, subtype, co2_saved_kg, water_saved_liters, eco_points_reward)
SELECT id, 'General', 5.50, 850.00, 60 FROM categories WHERE name = 'Home & Living'
ON CONFLICT (category_id, subtype) DO UPDATE SET
    co2_saved_kg       = EXCLUDED.co2_saved_kg,
    water_saved_liters = EXCLUDED.water_saved_liters,
    eco_points_reward  = EXCLUDED.eco_points_reward;

INSERT INTO eco_impact_benchmarks (category_id, subtype, co2_saved_kg, water_saved_liters, eco_points_reward)
SELECT id, 'General', 4.20, 580.00, 50 FROM categories WHERE name = 'Hobbies & Collectibles'
ON CONFLICT (category_id, subtype) DO UPDATE SET
    co2_saved_kg       = EXCLUDED.co2_saved_kg,
    water_saved_liters = EXCLUDED.water_saved_liters,
    eco_points_reward  = EXCLUDED.eco_points_reward;

INSERT INTO eco_impact_benchmarks (category_id, subtype, co2_saved_kg, water_saved_liters, eco_points_reward)
SELECT id, 'General', 6.80, 900.00, 70 FROM categories WHERE name = 'Sports & Outdoor'
ON CONFLICT (category_id, subtype) DO UPDATE SET
    co2_saved_kg       = EXCLUDED.co2_saved_kg,
    water_saved_liters = EXCLUDED.water_saved_liters,
    eco_points_reward  = EXCLUDED.eco_points_reward;

INSERT INTO eco_impact_benchmarks (category_id, subtype, co2_saved_kg, water_saved_liters, eco_points_reward)
SELECT id, 'General', 3.00, 450.00, 40 FROM categories WHERE name = 'Other'
ON CONFLICT (category_id, subtype) DO UPDATE SET
    co2_saved_kg       = EXCLUDED.co2_saved_kg,
    water_saved_liters = EXCLUDED.water_saved_liters,
    eco_points_reward  = EXCLUDED.eco_points_reward;

-- Migrasi akun Admin QC lama (jika ada) & pastikan akun admintz@thriftzone.id tersedia (password: "password123")
UPDATE users
SET email    = 'admintz@thriftzone.id',
    password = '$2y$10$sYmMIQtMoUcAXafn/U23B.O/TB59xPck46.QHJVqG1RWkJ4ooL21e',
    role     = 'admin_qc'
WHERE email = 'qc@thriftzone.id'
  AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'admintz@thriftzone.id');

INSERT INTO users (name, email, password, role)
VALUES (
    'Admin QC ThriftZone',
    'admintz@thriftzone.id',
    '$2y$10$sYmMIQtMoUcAXafn/U23B.O/TB59xPck46.QHJVqG1RWkJ4ooL21e',
    'admin_qc'
)
ON CONFLICT (email) DO NOTHING;

-- ============================================================================
-- BAGIAN D: ANTI-IMPERSONASI - NAMA TOKO / PROFIL WAJIB UNIK
-- Kunci unik dinormalisasi: huruf kecil + hanya huruf/angka, sehingga
-- "Bondandon", "bondandon", "Bond andon" dan "BONDANDON" dianggap SAMA.
-- Duplikat lama dirapikan dulu (akun Admin QC atau akun tertua mempertahankan
-- nama; akun lain diberi akhiran "(id)") agar pembuatan index tidak gagal.
-- Idempoten: aman dijalankan berulang kali pada auto-deploy.
-- ============================================================================
WITH ranked AS (
    SELECT id,
           ROW_NUMBER() OVER (
               PARTITION BY lower(regexp_replace(name, '[^[:alnum:]]', '', 'g'))
               ORDER BY (role = 'admin_qc') DESC, id ASC
           ) AS rn
    FROM users
)
UPDATE users u
SET name = left(u.name, 90) || ' (' || u.id || ')'
FROM ranked r
WHERE r.id = u.id
  AND r.rn > 1;

CREATE UNIQUE INDEX IF NOT EXISTS uq_users_name_normalized
    ON users ((lower(regexp_replace(name, '[^[:alnum:]]', '', 'g'))));

-- ============================================================================
-- BAGIAN E: STARTUP ALIGNMENT UPGRADE
--   1. Default commission_rate bertingkat (Tier 1 = 18.00%)
--   2. Garansi Uji Fungsi 2x24 Jam & Alur Komplain / Retur pada orders
--      (tanpa mengubah CHECK constraint orders.status)
--   3. Kode Alasan Penolakan Terstruktur pada consignment_inbounds
-- Idempoten 100%: aman dijalankan berulang kali di produksi.
-- ============================================================================
ALTER TABLE order_items
    ALTER COLUMN commission_rate SET DEFAULT 18.00;

ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS shipped_at TIMESTAMP NULL,
    ADD COLUMN IF NOT EXISTS warranty_expires_at TIMESTAMP NULL,
    ADD COLUMN IF NOT EXISTS dispute_status VARCHAR(30) NOT NULL DEFAULT 'NONE',
    ADD COLUMN IF NOT EXISTS dispute_reason TEXT NULL,
    ADD COLUMN IF NOT EXISTS dispute_proof VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS dispute_opened_at TIMESTAMP NULL,
    ADD COLUMN IF NOT EXISTS dispute_resolved_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS dispute_resolved_at TIMESTAMP NULL,
    ADD COLUMN IF NOT EXISTS dispute_resolution_note TEXT NULL;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'chk_orders_dispute_status'
          AND conrelid = 'orders'::regclass
    ) THEN
        ALTER TABLE orders
            ADD CONSTRAINT chk_orders_dispute_status
            CHECK (dispute_status IN ('NONE', 'OPEN', 'RESOLVED_REFUND', 'RESOLVED_RELEASE'));
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS idx_orders_dispute_status
    ON orders(dispute_status)
    WHERE dispute_status <> 'NONE';

ALTER TABLE consignment_inbounds
    ADD COLUMN IF NOT EXISTS rejection_reason_code VARCHAR(50) NULL;

-- ============================================================================
-- BAGIAN F: GALERI MULTI-FOTO PRODUK (MIN 1, MAKS 8) & DEFECT PIN PER SLIDE
-- Idempoten 100%: aman dijalankan berulang kali di produksi.
-- ============================================================================
CREATE TABLE IF NOT EXISTS item_photos (
    id SERIAL PRIMARY KEY,
    item_id INT NOT NULL REFERENCES items(id) ON DELETE CASCADE,
    photo_path VARCHAR(255) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_item_photos_item
    ON item_photos(item_id, sort_order, id);

-- Backfill otomatis foto utama eksisting ke item_photos untuk barang yang belum memiliki entri galeri
INSERT INTO item_photos (item_id, photo_path, sort_order)
SELECT i.id, i.photo, 0
FROM items i
WHERE COALESCE(TRIM(i.photo), '') <> ''
  AND NOT EXISTS (
      SELECT 1 FROM item_photos ip WHERE ip.item_id = i.id
  );

-- Tautkan Defect Pin ke slide foto tertentu (NULL = kompatibel ke foto utama / slide pertama)
ALTER TABLE item_defect_pins
    ADD COLUMN IF NOT EXISTS item_photo_id INT NULL REFERENCES item_photos(id) ON DELETE CASCADE;

CREATE INDEX IF NOT EXISTS idx_defect_pins_photo
    ON item_defect_pins(item_photo_id);

COMMIT;