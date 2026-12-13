# Tahap 3: Simulasi Perhitungan Aspek Ekonomi — ThriftZone V2

Dokumen ini menyajikan analisis **Aspek Ekonomi** secara kuantitatif untuk bahan presentasi mata kuliah E-Commerce. Seluruh parameter diselaraskan langsung dengan arsitektur aktual **ThriftZone V2** (komisi platform `20%` vs payout seller `80%`, kemasan otomatis `Reused Inbound Box + Stiker ThriftZone` seharga `Rp0` bagi pembeli, verifikasi 1 QRIS GoPay Merchant + kode unik 3 digit tanpa biaya API gateway, serta fitur sirkular `1-Click Re-Thrift`).

---

## 1. Model Pendapatan & Struktur Aliran Dana (Revenue & Cashflow Model)

| Komponen Aliran Dana | Pihak Pembayar | Pihak Penerima | Perlakuan Akuntansi di Sistem |
| :--- | :--- | :--- | :--- |
| **Harga Barang (GMV)** | Buyer | Escrow ThriftZone (`orders`) | Ditahan (`ESCROW_HELD`) hingga Buyer klik **Pesanan Selesai** |
| **Komisi Layanan QC & Platform (`20%`)** | Dipotong dari GMV | **Revenue ThriftZone** | Dicatat di `orders.platform_fee_total` & `payout_ledger.commission_amount` |
| **Net Payout Seller (`80%`)** | Dari Escrow | `users.wallet_balance` Seller | Cair saat `RELEASED/SETTLED`, ditarik ke Bank/E-Wallet via `seller_withdrawals` |
| **Ongkos Kirim (`Rp10.000` flat default)** | Buyer | Kurir Ekspedisi | *Pass-through* (margin Rp0 bagi platform) |
| **Reused Inbound Box + Stiker ThriftZone** | **Rp0 (Gratis)** untuk Buyer | Gudang QC ThriftZone | Kardus bekas inbound (`Rp0`), hanya biaya stiker & lakban (`Rp1.000`/paket) ditanggung dari komisi `20%` |
| **Kode Unik Verifikasi QRIS (`Rp1–Rp999`)** | Buyer | Rekening QRIS ThriftZone | Buffer rekonsiliasi mutasi 1 QRIS statis (tidak dihitung sebagai profit inti agar proyeksi konservatif) |

---

## 2. Unit Economics per Transaksi (Asumsi Base Case)

Berdasarkan rentang harga katalog terkurasi QC ThriftZone (`Rp50.000–Rp350.000` untuk Fashion, Sepatu, Collectibles, Utilities), digunakan asumsi **Average Order Value (AOV) = Rp150.000**.

### A. Pendapatan per Transaksi
- **GMV / AOV:** `Rp150.000`
- **Net Payout Seller (80%):** `Rp120.000`
- **Gross Revenue Platform (Komisi 20%):** **`Rp30.000`**

### B. Biaya Variabel per Transaksi (*Variable Cost / COGS*)

| Komponen Biaya Variabel | Estimasi / Transaksi | Keterangan Operasional |
| :--- | :---: | :--- |
| Operasional QC, Steam Steril & Tagging | Rp4.500 | Listrik steamer, disinfektan tekstil, tenaga part-time QC & pengukuran aktual |
| **Stiker Segel ThriftZone + Lakban Kertas** | **Rp1.000** | **Kardus/kemasan = Rp0** (*reused* dari paket inbound Seller, tanpa pesan kemasan pabrik) |
| Biaya MDR QRIS Merchant (konservatif 0,7%) | Rp1.150 | 0,7% × ~Rp160.500 *(catatan: kategori UMI ≤ Rp500rb = 0% sesuai aturan BI, sehingga margin riil bisa lebih tinggi)* |
| Biaya Transfer Pencairan Seller (BI-FAST) | Rp1.250 | Rp2.500/tarik saldo, asumsi rata-rata 1× withdraw per 2 barang terjual |
| Buffer Penyusutan, CS & Retur | Rp600 | Cadangan operasional 2% dari revenue |
| **Total Variable Cost (VC)** | **Rp8.500** | |

### C. Contribution Margin per Transaksi
- **Contribution Margin (CM):** `Rp30.000 - Rp8.500` = **Rp21.500 / transaksi**
- **Contribution Margin Ratio (CMR):** `21.500 / 30.000 × 100%` = **71,67%**

---

## 3. Struktur Biaya Tetap Bulanan (*Fixed Cost / OpEx*) & CAPEX Awal

### A. Fixed Cost Bulanan (Skala Startup Awal)

| Komponen Biaya Tetap (OpEx) | Biaya / Bulan | Keterangan |
| :--- | :---: | :--- |
| Infrastruktur Cloud GCP Compute Engine & Backup GCS | Rp450.000 | VM Docker (`nginx`, `php-apache`, `postgres:15`), domain gratis DuckDNS + SSL Let's Encrypt |
| Sewa Ruang Mini Gudang / Hub QC | Rp2.000.000 | Ruang penyimpanan rak, area inspeksi QC & area packing |
| Insentif Tim Operasional & Admin QC (2 orang part-time) | Rp3.500.000 | Penerimaan inbound, grading S/A/B/C, verifikasi QRIS, packing & pengiriman |
| Pemasaran Digital (TikTok / Instagram Ads & Konten) | Rp1.200.000 | Akuisisi Seller & Buyer + kampanye *Eco-Impact* |
| Listrik, Internet & Utilitas Gudang | Rp450.000 | Operasional harian hub QC |
| **Total Fixed Cost (FC) / Bulan** | **Rp7.600.000** | |

### B. Investasi Awal (*CAPEX*)

| Komponen Investasi Awal | Nominal |
| :--- | :---: |
| Steamer pakaian, meja inspeksi QC, meteran & lighting foto | Rp3.500.000 |
| Rak penyimpanan gudang & timbangan digital | Rp2.500.000 |
| Cetak awal 5.000 pcs stiker segel identitas ThriftZone + lakban kertas | Rp1.500.000 |
| Setup awal MVP, domain, & operasional peluncuran | Rp2.500.000 |
| **Total CAPEX Awal** | **Rp10.000.000** |

---

## 4. Analisis Titik Impas (*Break-Even Point* / BEP) & Keunggulan *Reused Packaging*

- **BEP (Unit):** `Rp7.600.000 / Rp21.500` = `353,49` ≈ **354 transaksi / bulan** (~12 transaksi / hari)
- **BEP GMV Bulanan:** `354 × Rp150.000` = **Rp53.100.000 / bulan**
- **BEP Net Revenue Platform:** `354 × Rp30.000` = **Rp10.620.000 / bulan**

### Dampak Finansial *Reused Inbound Box* vs Kemasan Pabrik Baru

| Indikator | Kemasan Pabrik Baru (rata-rata Rp3.500) | **Reused Inbound Box + Stiker (Rp1.000)** | Keunggulan ThriftZone |
| :--- | :---: | :---: | :---: |
| Variable Cost / Transaksi | Rp11.000 | **Rp8.500** | Hemat **Rp2.500 / paket** (-22,7% VC) |
| Contribution Margin / Transaksi | Rp19.000 | **Rp21.500** | **+Rp2.500 / transaksi** (+13,2% CM) |
| **Break-Even Point (BEP)** | 400 transaksi/bln | **354 transaksi/bln** | **Lebih cepat BEP 46 transaksi/bulan** |
| Penghematan Biaya Tahun 1 (6.090 tx) | — | **Rp15.225.000** | Langsung menambah laba bersih |
| Jejak Karbon Kemasan / Paket | 0,025 kg CO₂ | **0,005 kg CO₂** | **-80% emisi kemasan** (hemat 121,8 kg CO₂/tahun) |

---

## 5. Proyeksi Keuangan 12 Bulan, *Payback Period* & ROI

| Bulan | Transaksi | GMV (Rp) | Revenue 20% (Rp) | Variable Cost (Rp) | Fixed Cost (Rp) | Laba/Rugi Bersih (Rp) | Kas Kumulatif* (Rp) |
| :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **B1** | 120 | 18.000.000 | 3.600.000 | 1.020.000 | 7.600.000 | -5.020.000 | -15.020.000 |
| **B2** | 160 | 24.000.000 | 4.800.000 | 1.360.000 | 7.600.000 | -4.160.000 | -19.180.000 |
| **B3** | 210 | 31.500.000 | 6.300.000 | 1.785.000 | 7.600.000 | -3.085.000 | -22.265.000 |
| **B4** | 270 | 40.500.000 | 8.100.000 | 2.295.000 | 7.600.000 | -1.795.000 | -24.060.000 |
| **B5** | 340 | 51.000.000 | 10.200.000 | 2.890.000 | 7.600.000 | -290.000 | **-24.350.000** *(Peak)* |
| **B6** | **420** | 63.000.000 | 12.600.000 | 3.570.000 | 7.600.000 | **+1.430.000** | -22.920.000 |
| **B7** | 510 | 76.500.000 | 15.300.000 | 4.335.000 | 7.600.000 | +3.365.000 | -19.555.000 |
| **B8** | 610 | 91.500.000 | 18.300.000 | 5.185.000 | 7.600.000 | +5.515.000 | -14.040.000 |
| **B9** | 720 | 108.000.000 | 21.600.000 | 6.120.000 | 7.600.000 | +7.880.000 | -6.160.000 |
| **B10** | **820** | 123.000.000 | 24.600.000 | 6.970.000 | 7.600.000 | +10.030.000 | **+3.870.000** *(BEP Kas)* |
| **B11** | 910 | 136.500.000 | 27.300.000 | 7.735.000 | 7.600.000 | +11.965.000 | +15.835.000 |
| **B12** | 1.000 | 150.000.000 | 30.000.000 | 8.500.000 | 7.600.000 | **+13.900.000** | **+29.735.000** |
| **Total** | **6.090** | **913.500.000** | **182.700.000** | **51.765.000** | **91.200.000** | **+39.735.000** | **+29.735.000** |

*\*Kas Kumulatif dimulai dari `-Rp10.000.000` (CAPEX Awal).*

- **Kebutuhan Modal Total (*Seed Capital* = CAPEX + Runway Defisit B1–B5):** **Rp24.350.000** (~Rp25 juta)
- **Titik Profit Operasional Bulanan:** **Bulan ke-6** (`420` transaksi, profit `+Rp1.430.000`)
- **Payback Period:** **9,61 bulan** (Bulan ke-10)
- **ROI Tahun 1:** **163,2%** terhadap *peak seed capital* (`Rp24,35 jt`) / **297,4%** net cash ROI terhadap CAPEX (`Rp10 jt`)

---

## 6. Nilai Tambah Ekonomi Inovasi: 1-Click "Re-Thrift" (*Circular LTV*)

**Simulasi 1 Aset Fisik:** *Jaket Denim Vintage* (harga awal `Rp200.000`, resale `85%` per siklus, CAC awal Seller `Rp15.000`):

| Siklus (`cycle_count`) | Harga Jual | Revenue Platform (20%) | Variable Cost | Contribution Margin | CAC Pasokan | Net Kontribusi Setelah CAC | Eco-Impact Kumulatif |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **Cycle #1** (Seller A → Buyer B) | Rp200.000 | Rp40.000 | Rp8.500 | Rp31.500 | Rp15.000 | **Rp16.500** | 16,2 kg CO₂ · 6.800 L |
| **Cycle #2** (Buyer B Re-Thrift → Buyer C) | Rp170.000 | Rp34.000 | Rp8.500 | Rp25.500 | **Rp0** | **Rp25.500** | 32,4 kg CO₂ · 13.600 L |
| **Cycle #3** (Buyer C Re-Thrift → Buyer D) | Rp144.500 | Rp28.900 | Rp8.500 | Rp20.400 | **Rp0** | **Rp20.400** | **48,6 kg CO₂ · 20.400 L** |
| **Total 3 Siklus (1 Aset Fisik)** | **Rp514.500** | **Rp102.900** | **Rp25.500** | **Rp77.400** | **Rp15.000** | **Rp62.400** | **3× Lipat Dampak Hijau** |

- **Revenue Multiplier per 1 Aset Fisik:** **2,57×** (`Rp102.900` vs `Rp40.000`)
- **Net Contribution Multiplier setelah CAC:** **3,78×** (`Rp62.400` vs `Rp16.500`)

---

## 7. Analisis Sensitivitas (Bulan ke-12) & Valuasi Dampak Lingkungan

### A. Simulasi 3 Skenario (Bulan ke-12, Fixed Cost Rp7.600.000/bulan)

| Skenario | Volume / Bulan | AOV | GMV / Bulan | Revenue 20% | Variable Cost | Laba Bersih / Bulan | Net Margin |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **Pesimis** | 500 tx | Rp110.000 | Rp55.000.000 | Rp11.000.000 | Rp4.250.000 | **-Rp850.000** | -7,7% |
| **Moderat (Base)** | 1.000 tx | Rp150.000 | Rp150.000.000 | Rp30.000.000 | Rp8.500.000 | **+Rp13.900.000** | **46,3%** |
| **Optimis** | 1.400 tx | Rp185.000 | Rp259.000.000 | Rp51.800.000 | Rp11.900.000 | **+Rp32.300.000** | **62,4%** |

### B. Proyeksi Dampak Ekonomi Sirkular & ESG Tahun 1 (`6.090` Transaksi)
Berdasarkan rata-rata tertimbang `eco_impact_benchmarks` (**8,60 kg CO₂** & **2.826 liter air** per transaksi):
- **Total Emisi CO₂ Dihemat:** **52,34 ton CO₂**
- **Total Air Bersih Dihemat:** **17.210.340 liter air** (~17,2 juta liter)
- **Penghematan Limbah & Biaya Kemasan:** **6.090 kardus/kemasan bekas dipakai ulang** (hemat **Rp15.225.000** & **121,8 kg CO₂**).
