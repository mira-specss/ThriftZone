# Tahap 3: Simulasi Perhitungan Aspek Ekonomi — ThriftZone V2 (Startup Baseline)

Dokumen ini menyajikan analisis **Aspek Ekonomi** secara kuantitatif yang 100% selaras dengan codebase **ThriftZone V2** versi Startup: **Komisi Bertingkat per item (`18% / 13% / 9%`, blended `15%`)**, **Garansi Uji Fungsi 2×24 Jam** terintegrasi Escrow, **Jalur QC Terpisah (Cepat vs Khusus Uji Fungsi)**, **Stiker Segel QR Product Passport** pada **Reused Inbound Box (`Rp0` untuk Buyer)**, serta **1-Click Re-Thrift** dengan pengingat `≥ 60 hari`.

---

## 1. Model Pendapatan & Struktur Aliran Dana (Tiered Commission & Escrow)

### Skema Komisi Bertingkat per Item (`includes/v2_helpers.php`)

| Tier Harga Barang | Komisi Platform | Net Payout Seller | Peran dalam Bauran GMV |
| :--- | :---: | :---: | :--- |
| **Tier 1:** `< Rp300.000` | **18%** | **82%** | Volume tinggi (Fashion, Home & Living, Buku, Aksesoris) |
| **Tier 2:** `Rp300.000 – Rp1.500.000` *(inklusif)* | **13%** | **87%** | Sneakers, Gadget, Periferal PC, Collectibles, Outdoor |
| **Tier 3:** `> Rp1.500.000` | **9%** | **91%** | *High-ticket* (Komponen PC/GPU, Laptop, Kamera, Sepeda) |
| **Blended Startup Baseline (`AOV Rp180.000`)** | **15%** (`Rp27.000`) | **85%** (`Rp153.000`) | Rata-rata tertimbang lintas 6 kategori MECE |

### Aliran Dana di Sistem (`orders`, `order_items`, `payout_ledger`)

| Komponen Aliran Dana | Pihak Pembayar | Pihak Penerima | Perlakuan Akuntansi di Sistem |
| :--- | :--- | :--- | :--- |
| **Harga Barang (GMV)** | Buyer | Escrow ThriftZone (`orders`) | Ditahan (`ESCROW_HELD`) selama pengiriman & **Garansi Uji Fungsi 2×24 Jam** |
| **Komisi Layanan QC & Platform (`18%/13%/9%`)** | Dipotong per item | **Net Revenue ThriftZone** | Dihitung per item di `checkout.php` → `order_items.commission_rate` & `payout_ledger` |
| **Net Payout Seller (`82%/87%/91%`)** | Dari Escrow | `users.wallet_balance` Seller | Cair saat `Delivered/RELEASED`, ditarik ke Bank/E-Wallet via `seller_withdrawals` |
| **Ongkos Kirim (`Rp10.000` default)** | Buyer | Kurir Ekspedisi | *Pass-through* (margin Rp0 bagi platform) |
| **Reused Inbound Box + Stiker Segel QR** | **Rp0 (Gratis)** untuk Buyer | Gudang QC ThriftZone | Kardus bekas inbound (`Rp0`), biaya cetak stiker QR & lakban (`Rp1.200`/paket) dihitung dalam VC |
| **Kode Unik Verifikasi QRIS (`Rp1–Rp999`)** | Buyer | Rekening QRIS ThriftZone | Buffer rekonsiliasi mutasi QRIS statis (tidak dihitung sebagai profit inti agar konservatif) |

---

## 2. Unit Economics per Transaksi (Startup Baseline)

Dengan bauran 6 kategori *Curated Garage Sale* (termasuk *Electronics & PC* serta *Hobbies & Collectibles*), digunakan asumsi **Blended Average Order Value (AOV) = Rp180.000** dan **Blended Take Rate = 15%**.

### A. Pendapatan per Transaksi
- **Blended GMV / AOV:** **`Rp180.000`**
- **Blended Net Payout Seller (85%):** `Rp153.000`
- **Blended Net Revenue Platform (15%):** **`Rp27.000`**

### B. Biaya Variabel per Transaksi (*Variable Cost / COGS*)

| Komponen Biaya Variabel | Estimasi / Transaksi | Keterangan Operasional |
| :--- | :---: | :--- |
| Operasional QC (Jalur Cepat & Jalur Khusus Uji Fungsi) | Rp6.000 | Tenaga part-time inspektor, listrik steamer & *test bench* elektronik, disinfektan tekstil |
| **Stiker Segel QR Product Passport + Lakban Kertas** | **Rp1.200** | **Kardus/kemasan = Rp0** (*reused* dari paket inbound Seller) + label stiker QR termal `100×60 mm` |
| Biaya MDR QRIS Merchant (0,7%) | Rp1.330 | 0,7% × ~Rp190.500 (subtotal + ongkir + kode unik) |
| Biaya Transfer Pencairan Seller (BI-FAST) | Rp1.250 | Rp2.500/tarik saldo, rata-rata 1× withdraw per 2 barang terjual |
| **Buffer Garansi Uji Fungsi 2×24 Jam, Retur & CS** | **Rp2.720** | Cadangan risiko klaim retur, re-inspeksi `IN_QC`, dan dukungan CS (~10% dari revenue) |
| **Total Variable Cost (VC)** | **Rp12.500** | |

### C. Contribution Margin per Transaksi
- **Contribution Margin (CM):** `Rp27.000 - Rp12.500` = **`Rp14.500 / transaksi`**
- **Contribution Margin Ratio (CMR):** `14.500 / 27.000 × 100%` = **`53,7%`** (`53,70%`)

---

## 3. Struktur Step-Fixed OpEx, CAPEX & Seed Capital

### A. Step-Fixed OpEx Bulanan (2 Tahap Kapasitas di Tahun 1)

| Komponen Biaya Tetap (OpEx) | Fase 1: Bulan 1–7 | Fase 2: Bulan 8–12 | Keterangan |
| :--- | :---: | :---: | :--- |
| Infrastruktur Cloud GCP Compute Engine & Backup GCS | Rp500.000 | Rp650.000 | VM Docker (`nginx`, `php:8.2-apache`, `postgres:15`) + SSL Let's Encrypt |
| Sewa Ruang Mini Gudang / Hub QC | Rp2.000.000 | Rp2.500.000 | Rak penyimpanan, meja *Fast-Track*, & *test bench* Jalur Khusus |
| Tim Operasional, Admin QC & CS Garansi | Rp3.500.000 | Rp5.500.000 | 2 staf awal (B1–B7) → tambah 1 spesialis QC Elektronik & CS Komplain (B8–B12) |
| Pemasaran Digital & Aktivasi Komunitas Kampus | Rp1.500.000 | Rp2.250.000 | Konten QC Reels/TikTok, iklan akuisisi, program drop-off kampus |
| Listrik, Internet & Utilitas Gudang | Rp500.000 | Rp600.000 | Operasional harian hub QC |
| **Total Step-Fixed OpEx / Bulan** | **Rp8.000.000** | **Rp11.500.000** | Total OpEx Tahun 1 = `(7 × 8 jt) + (5 × 11,5 jt)` = **Rp113.500.000** |

### B. Investasi Awal (*CAPEX*) & Kebutuhan *Seed Capital*

| Komponen Investasi Awal (CAPEX) | Nominal |
| :--- | :---: |
| Steamer pakaian, meja inspeksi QC, *test bench* uji elektronik dasar (PSU/multimeter/kabel) | Rp4.500.000 |
| Rak penyimpanan gudang, timbangan digital & printer label termal stiker QR | Rp3.200.000 |
| Cetak awal gulungan stiker segel QR ThriftZone & lakban kertas ramah lingkungan | Rp1.800.000 |
| Setup awal infrastruktur, legalitas/domain, & aktivasi peluncuran perdana | Rp2.500.000 |
| **Total CAPEX Awal** | **Rp12.000.000** |
| **Runway Defisit Operasional B1–B9 + Penyangga Modal Kerja** | **Rp43.000.000** |
| **Total Kebutuhan Seed Capital** | **Rp55.000.000** |

---

## 4. Analisis Titik Impas (*Break-Even Point* / BEP) & Keunggulan *Reused Packaging*

### A. BEP Operasional Bulanan (Step-Fixed)
- **Bulan 1–7 (`OpEx Rp8.000.000`):**
  - **BEP Unit:** `Rp8.000.000 / Rp14.500` = `551,72` ≈ **`552 transaksi / bulan`** (~18 tx/hari)
  - **BEP GMV:** `552 × Rp180.000` = **`Rp99.360.000 / bulan`**
  - **BEP Net Revenue:** `552 × Rp27.000` = **`Rp14.904.000 / bulan`**
- **Bulan 8–12 (`OpEx Rp11.500.000`):**
  - **BEP Unit:** `Rp11.500.000 / Rp14.500` = `793,10` ≈ **`794 transaksi / bulan`** (~26 tx/hari)
  - **BEP GMV:** `794 × Rp180.000` = **`Rp142.920.000 / bulan`**
  - **BEP Net Revenue:** `794 × Rp27.000` = **`Rp21.438.000 / bulan`**

### B. Dampak Finansial *Reused Inbound Box* vs Kemasan Pabrik Baru

| Indikator | Kemasan Pabrik Baru (rata-rata Rp3.700) | **Reused Inbound Box + Stiker QR (Rp1.200)** | Keunggulan ThriftZone |
| :--- | :---: | :---: | :--- |
| Variable Cost / Transaksi | Rp15.000 | **Rp12.500** | Hemat **Rp2.500 / paket** (-16,7% VC) |
| Contribution Margin / Transaksi | Rp12.000 | **Rp14.500** | **+Rp2.500 / transaksi** (+20,8% CM) |
| BEP Fase 1 (`OpEx Rp8 jt`) | 667 tx/bln | **552 tx/bln** | **Lebih cepat BEP 115 tx/bulan** |
| BEP Fase 2 (`OpEx Rp11,5 jt`) | 959 tx/bln | **794 tx/bln** | **Lebih cepat BEP 165 tx/bulan** |
| Penghematan Biaya Tahun 1 (`5.900 tx`) | — | **Rp14.750.000** | Menekan *cash burn* Tahun 1 secara signifikan |
| Jejak Karbon Kemasan / Paket | 0,025 kg CO₂ | **0,005 kg CO₂** | **-80% emisi kemasan** (hemat 118 kg CO₂/tahun) |

---

## 5. Proyeksi Keuangan Tahun 1 (`5.900` Transaksi) & *Payback Period*

### A. Proyeksi Bulanan Tahun ke-1 (`CAPEX Awal = Rp12.000.000`, `Seed Capital = Rp55.000.000`)

| Bulan | Transaksi | GMV (Rp) | Net Revenue 15% (Rp) | Variable Cost (Rp) | Step-Fixed OpEx (Rp) | Laba/Rugi Ops (Rp) | Kas Kumulatif* (Rp) | Saldo Kas Seed** (Rp) |
| :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **B1** | 100 | 18.000.000 | 2.700.000 | 1.250.000 | 8.000.000 | -6.550.000 | -18.550.000 | 36.450.000 |
| **B2** | 140 | 25.200.000 | 3.780.000 | 1.750.000 | 8.000.000 | -5.970.000 | -24.520.000 | 30.480.000 |
| **B3** | 190 | 34.200.000 | 5.130.000 | 2.375.000 | 8.000.000 | -5.245.000 | -29.765.000 | 25.235.000 |
| **B4** | 250 | 45.000.000 | 6.750.000 | 3.125.000 | 8.000.000 | -4.375.000 | -34.140.000 | 20.860.000 |
| **B5** | 320 | 57.600.000 | 8.640.000 | 4.000.000 | 8.000.000 | -3.360.000 | -37.500.000 | 17.500.000 |
| **B6** | 400 | 72.000.000 | 10.800.000 | 5.000.000 | 8.000.000 | -2.200.000 | -39.700.000 | 15.300.000 |
| **B7** | 500 | 90.000.000 | 13.500.000 | 6.250.000 | 8.000.000 | -750.000 | -40.450.000 | 14.550.000 |
| **B8** | 600 | 108.000.000 | 16.200.000 | 7.500.000 | 11.500.000 | -2.800.000 | -43.250.000 | 11.750.000 |
| **B9** | 720 | 129.600.000 | 19.440.000 | 9.000.000 | 11.500.000 | -1.060.000 | **-44.310.000** *(Peak)* | **10.690.000** *(Min)* |
| **B10** | **810** | 145.800.000 | 21.870.000 | 10.125.000 | 11.500.000 | **+245.000** | -44.065.000 | 10.935.000 |
| **B11** | 890 | 160.200.000 | 24.030.000 | 11.125.000 | 11.500.000 | +1.405.000 | -42.660.000 | 12.340.000 |
| **B12** | 980 | 176.400.000 | 26.460.000 | 12.250.000 | 11.500.000 | **+2.710.000** | **-39.950.000** | **15.050.000** |
| **Total Y1** | **5.900** | **1.062.000.000** | **159.300.000** | **73.750.000** | **113.500.000** | **-27.950.000** | **-39.950.000** | **15.050.000** |

*\*Kas Kumulatif dimulai dari `-Rp12.000.000` (CAPEX Awal).*  
*\*\*Saldo Kas Seed = `Rp55.000.000` + Kas Kumulatif. Penyangga kas minimum di Bulan ke-9 tetap aman di `+Rp10.690.000`.*

### B. Proyeksi Pelunasan Modal Tahun ke-2 (*Payback Period Bulan ke-20–21*)

Dengan ekspansi operasional Tahun ke-2 (`OpEx Rp14.500.000/bulan`, `CM Rp14.500/tx` → BEP `1.000 tx/bln`) dan pertumbuhan transaksi organik + *Re-Thrift*:

| Bulan | Transaksi | Contribution Margin (Rp) | OpEx Tahun 2 (Rp) | Laba Operasional (Rp) | Kas Kumulatif (Rp) |
| :---: | :---: | :---: | :---: | :---: | :---: |
| **B13** | 1.060 | 15.370.000 | 14.500.000 | +870.000 | -39.080.000 |
| **B14** | 1.140 | 16.530.000 | 14.500.000 | +2.030.000 | -37.050.000 |
| **B15** | 1.220 | 17.690.000 | 14.500.000 | +3.190.000 | -33.860.000 |
| **B16** | 1.300 | 18.850.000 | 14.500.000 | +4.350.000 | -29.510.000 |
| **B17** | 1.380 | 20.010.000 | 14.500.000 | +5.510.000 | -24.000.000 |
| **B18** | 1.450 | 21.025.000 | 14.500.000 | +6.525.000 | -17.475.000 |
| **B19** | 1.500 | 21.750.000 | 14.500.000 | +7.250.000 | -10.225.000 |
| **B20** | 1.550 | 22.475.000 | 14.500.000 | +7.975.000 | **-2.250.000** |
| **B21** | **1.600** | 23.200.000 | 14.500.000 | **+8.700.000** | **+6.450.000** *(Payback!)* |

- **Arus Kas Operasional Positif:** **Bulan ke-10** (`+Rp245.000/bulan`)
- **Payback Period:** **Bulan ke-20–21** (tepatnya **20,26 bulan**, menutup penuh CAPEX `Rp12 jt` + seluruh defisit operasional awal)

---

## 6. Nilai Tambah Ekonomi Inovasi: 1-Click "Re-Thrift" (*Circular LTV*)

**Simulasi 1 Aset Fisik (Tier 2 → Tier 1):** *Keyboard Mechanical / Sepatu Sneakers* (harga awal `Rp350.000`, resale `85%` per siklus, CAC awal Seller `Rp15.000`):

| Siklus (`cycle_count`) | Harga Jual | Tarif Tier | Revenue Platform | VC | CM | CAC Pasokan | Net Kontribusi Setelah CAC |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **Cycle #1** (Seller A → Buyer B) | Rp350.000 | 13% | Rp45.500 | Rp12.500 | Rp33.000 | Rp15.000 | **Rp18.000** |
| **Cycle #2** (Buyer B Re-Thrift → Buyer C) | Rp297.500 | 18% | Rp53.550 | Rp12.500 | Rp41.050 | **Rp0** | **Rp41.050** |
| **Cycle #3** (Buyer C Re-Thrift → Buyer D) | Rp252.875 | 18% | Rp45.518 | Rp12.500 | Rp33.018 | **Rp0** | **Rp33.018** |
| **Total 3 Siklus (1 Aset Fisik)** | **Rp900.375** | — | **Rp144.568** | **Rp37.500** | **Rp107.068** | **Rp15.000** | **Rp92.068** |

- **Revenue Multiplier per 1 Aset Fisik:** **3,18×** (`Rp144.568` vs `Rp45.500`)
- **Net Contribution Multiplier setelah CAC:** **5,11×** (`Rp92.068` vs `Rp18.000`)

---

## 7. Analisis Sensitivitas (Bulan ke-12) & Dampak ESG Tahun 1

### A. Simulasi 3 Skenario (Bulan ke-12, Step-Fixed OpEx Rp11.500.000/bulan, Blended Take Rate 15%)

| Skenario | Volume / Bulan | AOV | GMV / Bulan | Net Revenue (15%) | Variable Cost (`Rp12,5rb`) | Laba/Rugi Ops / Bulan | Operating Margin |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **Pesimis** | 650 tx | Rp150.000 | Rp97.500.000 | Rp14.625.000 | Rp8.125.000 | **-Rp5.000.000** | -34,2% |
| **Moderat (Startup Baseline)** | **980 tx** | **Rp180.000** | **Rp176.400.000** | **Rp26.460.000** | **Rp12.250.000** | **+Rp2.710.000** | **+10,2%** |
| **Optimis** | 1.300 tx | Rp210.000 | Rp273.000.000 | Rp40.950.000 | Rp16.250.000 | **+Rp13.200.000** | **+32,2%** |

### B. Proyeksi Dampak Ekonomi Sirkular & ESG Tahun 1 (`5.900` Transaksi)
Berdasarkan rata-rata tertimbang `eco_impact_benchmarks` (**8,60 kg CO₂** & **2.826 liter air** per transaksi):
- **Total Emisi CO₂ Dihemat:** **50,74 ton CO₂**
- **Total Air Bersih Dihemat:** **16.673.400 liter air** (~16,7 juta liter)
- **Penghematan Limbah & Biaya Kemasan:** **5.900 kardus/kemasan bekas dipakai ulang** (hemat **Rp14.750.000** & **118 kg CO₂**).
