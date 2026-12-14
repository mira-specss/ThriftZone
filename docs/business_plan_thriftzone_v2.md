# BUSINESS PLAN: THRIFTZONE V2
### *Managed Curated Garage Sale & Circular Preloved Marketplace Berbasis Adaptive Quality Control*

- **Live Platform:** https://thriftzone.duckdns.org
- **Repositori:** `github.com/mira-specss/ThriftZone` *(CI/CD Aktif & Hijau)*
- **Model Bisnis:** C2C *Managed Consignment* & *Curated Garage Sale* Berbasis Ekonomi Sirkular (Versi Startup Baseline)
- **Fokus Evaluasi:** Aspek Sistem · Aspek Ekonomi · Inovasi

---

## 1. Ringkasan Eksekutif (*Executive Summary*)

**ThriftZone V2** adalah platform e-commerce **Curated Garage Sale & Preloved Sirkular** lintas kategori (**Fashion, Electronics & PC, Home & Living, Hobbies & Collectibles, Sports & Outdoor, dan Other**) yang mentransformasi pasar barang bekas C2C konvensional menjadi **ekosistem konsinyasi terkelola (*Managed Consignment*) yang terpercaya, transparan, dan berkelanjutan**.

Pasar barang *preloved* di Indonesia bertumbuh pesat di kalangan mahasiswa, *tech enthusiast*, kolektor, dan pekerja muda, namun masih terhambat oleh **4 masalah utama**: ketidakpastian kondisi fisik/fungsi barang (*asymmetric information*), maraknya akun tiruan (*store impersonation*) & penipuan transfer, risiko barang elektronik/hobi rusak tanpa garansi uji, serta rendahnya perputaran ulang aset bekas (*linear consumption*).

ThriftZone V2 menjawab seluruh tantangan tersebut melalui kombinasi **Gudang QC Terpusat dengan Jalur Terpisah (Jalur Cepat vs Jalur Khusus Uji Fungsi)**, **4 Pilar Inovasi & Kepercayaan** (*Adaptive Category-Based QC + Defect Pinpointing + Stiker Segel QR Passport*, *Eco-Impact Meter + Zero-Waste Reused Packaging*, *Digital Wardrobe 1-Click Re-Thrift*, serta *Anti-Impersonation Storefront + Direct Seller Chat*), **Garansi Uji Fungsi 2×24 Jam dengan Perlindungan Escrow**, dan **Komisi Bertingkat Progresif (18% / 13% / 9%)** yang ramah bagi penjual barang *high-ticket* maupun *daily fashion*.

### Sorotan Kinerja Proyeksi Tahun Pertama (Skenario Startup Baseline)
- **Blended Average Order Value (AOV):** **Rp180.000** | **Komisi Bertingkat:** **18%** (`< Rp300rb`) · **13%** (`Rp300rb–Rp1,5jt`) · **9%** (`> Rp1,5jt`) → **Blended Take Rate 15% (`Rp27.000/tx`)**
- **Variable Cost (VC):** **Rp12.500/tx** | **Contribution Margin (CM):** **Rp14.500/tx (`53,7%`)**
- **Step-Fixed OpEx & BEP Operasional Bulanan:**
  - **Fase Awal (Bulan 1–7):** OpEx **Rp8.000.000/bulan** → **BEP 552 transaksi/bulan** (~18 tx/hari)
  - **Fase Ekspansi QC & CS (Bulan 8–12):** OpEx **Rp11.500.000/bulan** → **BEP 794 transaksi/bulan** (~26 tx/hari)
- **Kebutuhan Modal Total (*Seed Capital*):** **Rp55.000.000** *(CAPEX Awal Rp12.000.000 + Runway & Modal Kerja Rp43.000.000)*
- **Proyeksi Tahun 1 (`5.900` transaksi):** **GMV Rp1.062.000.000** · **Net Revenue Rp159.300.000** · **Arus Kas Operasional Positif di Bulan ke-10** (`810 tx`, `+Rp245.000`) · **Payback Period di Bulan ke-20–21**
- **Dampak Lingkungan Tahun 1 (`5.900` transaksi):** Menghemat **50,7+ ton CO₂** *(dengan kontribusi utama dari e-waste avoidance Electronics & PC sebesar 18,5 kg CO₂/unit)*, **16,6+ juta liter air**, dan mendaur ulang **5.900 kemasan** tanpa memproduksi kardus baru dari pabrik.

---

## 2. Latar Belakang Masalah & Analisis Pasar

### 2.1 Masalah (*Pain Points*) Pasar Preloved & Garage Sale C2C Saat Ini
1. **Asimetri Informasi & Standar Penilaian yang Kaku (Sisi Buyer):** Penilaian kondisi barang di marketplace C2C umumnya subjektif (*"90% mulus"*), tanpa pengujian fisik/fungsi independen. Banyak platform hanya cocok untuk pakaian dan gagal mengakomodasi pengecekan komponen PC/elektronik, figure koleksi, maupun peralatan rumah tangga.
2. **Risiko Penipuan Akun Tiruan & Ketiadaan Garansi Uji Fungsi:** Nama toko mudah diduplikasi (*impersonation* memakai spasi, huruf mirip Cyrillic, atau kata *"Official/Resmi"*), sementara pembeli barang bekas elektronik/hobi tidak memiliki jendela garansi uji fungsi yang terintegrasi dengan penahanan dana *escrow*.
3. **Komisi Flat yang Memberatkan Barang *High-Ticket* (Sisi Seller):** Skema komisi flat tinggi membuat penjual komponen PC, laptop, atau *collectibles* bernilai >Rp1,5 juta enggan menitipkan barangnya di konsinyasi.
4. **Limbah Kemasan Baru & Konsumsi Linear (Sisi Lingkungan):** Pengiriman barang bekas masih sering menggunakan plastik polymailer dan kardus pabrik baru, dan barang yang sudah dibeli berhenti di lemari/rak tanpa pengingat maupun mekanisme jual ulang instan.

### 2.2 Kurasi 6 Kategori *Garage Sale* (Prinsip MECE) & Jalur QC Terpisah
Agar mencakup seluruh kebutuhan *Curated Garage Sale* secara efisien tanpa *bottleneck* di gudang, ThriftZone V2 mengelompokkan **6 kategori terkurasi MECE** ke dalam **2 Jalur QC** operasional:

| # | Kategori Utama | Jalur QC | Sub-Tipe Terkurasi | Benchmark Eco-Impact / Unit | Peran Strategis Bisnis |
| :---: | :--- | :---: | :--- | :---: | :--- |
| 1 | **Fashion** | **Jalur Cepat** | Pakaian · Sepatu · Tas & Dompet · Aksesoris Fashion | 8,5 – 16,2 kg CO₂ · 2.700 – 6.800 L air | Volume transaksi tinggi & penggerak *Re-Thrift* |
| 2 | **Electronics & PC** | **Jalur Khusus (Uji Fungsi)** | PC & Komponen · Laptop & Gadget · Audio & Kamera · Aksesoris Elektronik | **18,5 kg CO₂** · 1.200 L air *(160 pts)* | *High-ticket AOV booster* & *e-waste avoidance* |
| 3 | **Home & Living** | **Jalur Cepat** | Peralatan Dapur · Furnitur & Dekorasi · Perkakas · Kebutuhan Rumah | 5,5 kg CO₂ · 850 L air *(60 pts)* | Kebutuhan praktis mahasiswa/kosan & rumah tangga |
| 4 | **Hobbies & Collectibles** | **Jalur Khusus (Uji Fungsi)** | Figure & Model Kit · Konsol & Video Game · Buku & Komik · Musik & Memorabilia | 4,2 kg CO₂ · 580 L air *(50 pts)* | Komunitas loyal dengan kebutuhan inspeksi detail tinggi |
| 5 | **Sports & Outdoor** | **Jalur Khusus (Uji Fungsi)** | Olahraga & Fitness · Camping & Hiking · Sepeda | 6,8 kg CO₂ · 900 L air *(70 pts)* | Tren gaya hidup aktif & cek keamanan struktur |
| 6 | **Other** | **Jalur Cepat** | Alat Tulis & Kantor · Otomotif · Lainnya | 3,0 kg CO₂ · 450 L air *(40 pts)* | Penampung universal barang layak pakai lainnya |

### 2.3 Segmen Pasar & Target Pengguna (*STP*)
- **Segmentasi Demografis:** Mahasiswa, *first-jobber*, *PC/tech enthusiast*, kolektor hobi, dan keluarga muda usia **18–35 tahun** di kota urban & kampus (Bandung, Jabodetabek, Surabaya, Yogyakarta, Semarang) kelas menengah (*SES B–C+*).
- **Psikografis:** *Value-seeker* yang mengutamakan kepastian kondisi/fungsi serta garansi uji, pecinta barang *preloved/upgrade PC/collectibles*, dan *eco-conscious consumer*.
- **Target Awal (*Beachhead Market*):** Ekosistem mahasiswa, komunitas teknologi/hobi, dan *thrifting* di Bandung Raya & Jabodetabek dengan target **5.900 transaksi** (`GMV Rp1,062 miliar`) di Tahun ke-1.
- **Positioning:** *"Platform Curated Garage Sale & preloved sirkular pertama di Indonesia dengan jalur QC adaptif + uji fungsi elektronik, Defect Pinpointing interaktif, Stiker Segel QR Product Passport, Garansi Uji Fungsi 2×24 Jam, komisi bertingkat adil (9%–18%), kemasan zero-waste gratis, dan 1-Click Re-Thrift."*

### 2.4 Analisis Kompetitor

| Fitur / Aspek | Marketplace C2C Umum (Carousell / Tokopedia Preloved) | Thrift Shop Instagram / TikTok | **ThriftZone V2 (Startup Edition)** |
| :--- | :---: | :---: | :---: |
| Cakupan Barang Lintas Kategori (*Garage Sale*) | Ya (tanpa kurasi QC) | Mayoritas fashion saja | **Ya (6 Kategori MECE · 2 Jalur QC Terpisah)** |
| Inspeksi Fisik, Checklist Elektronik & Rubrik Adaptif | Tidak ada | Subjektif Seller | **Ya (4 Pilar Otomatis + Pre-Flight Test Elektronik → Grade S/A/B/C)** |
| Transparansi Cacat & Stiker Segel QR Passport | Hanya teks deskripsi | Foto/Video manual | **Ya (Defect Pinpointing + Cetak Stiker QR ke `/item.php?uid=`)** |
| Garansi Uji Fungsi 2×24 Jam & Alur Komplain Escrow | Terbatas / rawan sengketa | Tidak ada | **Ya (Timer 48 Jam Otomatis + Bukti Komplain + Resolusi Admin QC)** |
| Struktur Komisi Ramah *High-Ticket* | Flat / tidak transparan | Margin toko tertutup | **Ya (Bertingkat 18% / 13% / 9% + Kalkulator Real-Time)** |
| Etalase Toko Anti-Impersonasi & Chat Bertaut Produk | Rawan toko tiruan | Manual via DM/WA | **Ya (Indeks Unik DB + Bagikan Link Etalase + Direct Chat)** |
| Kemasan Pengiriman Zero-Waste Gratis | Plastik/kardus baru | Plastik/kardus baru | **Ya (Reused Inbound Box + Stiker QR ThriftZone, Rp0)** |
| Jual Ulang Instan (*Circular Re-Thrift*) | Upload manual dari nol | Tidak ada | **Ya (Digital Wardrobe + Pengingat ≥60 Hari + 1-Click Re-Thrift)** |

---

## 3. Proposisi Nilai & *Business Model Canvas* (BMC)

| Blok BMC | Rincian Strategi ThriftZone V2 (Startup Baseline) |
| :--- | :--- |
| **1. Customer Segments** | **Buyer:** Mahasiswa, pekerja muda, *tech/hobby enthusiast* (18–35 thn) pencari barang *garage sale* terverifikasi dengan perlindungan garansi uji fungsi. **Seller (Consignor):** Individu yang ingin *decluttering*, *upgrade* perangkat PC/gadget, atau memutar koleksi lama dengan komisi adil sesuai tier harga. |
| **2. Value Propositions** | **Bagi Buyer:** Kepastian kualitas objektif (Rubrik QC Adaptif S/A/B/C + *Checklist Uji Elektronik* + *Defect Pins*), **Garansi Uji Fungsi 2×24 Jam**, bebas salah toko (nama toko unik & pencarian toko), chat langsung tanya kondisi, perlindungan Escrow, kemasan *reused* gratis bersegel QR Passport. **Bagi Seller:** Titip jual terima beres dengan **komisi bertingkat adil (18% / 13% / 9% → net 82%–91%)**, kalkulator simulasi pendapatan real-time, tombol bagikan etalase publik, pencairan jelas ke Bank/E-Wallet, & 1-Click Re-Thrift. **Bagi Lingkungan:** *Eco-Impact Meter* terukur & *zero new packaging waste*. |
| **3. Channels** | Web App responsif (`https://thriftzone.duckdns.org`), tombol **Salin Link Etalase** untuk promosi organik Seller di IG/TikTok/X, konten inspeksi QC elektronik & *Defect Pinpointing*, komunitas kampus/PC/hobi, serta **Stiker Segel QR Product Passport** di setiap paket keluar. |
| **4. Customer Relationships** | Komunikasi langsung via **Chat Penjual** bertaut produk, perlindungan **Garansi Uji Fungsi 2×24 Jam** + alur komplain transparan, gamifikasi *Eco-Level*, serta **pengingat otomatis jual ulang (`≥ 60 hari`)** di *Digital Wardrobe*. |
| **5. Revenue Streams** | **Utama:** Komisi bertingkat per item (**18%** `<Rp300rb`, **13%** `Rp300rb–Rp1,5jt`, **9%** `>Rp1,5jt`) dengan **Blended Take Rate 15%** (`Rp27.000/tx` pada AOV `Rp180.000`). **Pendukung:** Kenaikan AOV lintas kategori, efisiensi *Reused Packaging*, dan *repeat revenue* nol-CAC dari **1-Click Re-Thrift**. |
| **6. Key Activities** | Operasional 2 jalur QC (**Jalur Cepat** & **Jalur Khusus Uji Fungsi**), pencetakan **Stiker Segel QR Passport**, verifikasi QRIS, pengemasan *Reused Box*, penanganan klaim Garansi 2×24 Jam, pencairan saldo Seller, serta pemantauan 4 KPI Startup live (*Blended AOV*, *Blended Take Rate*, *QC Rejection Rate*, *Re-Thrift Conversion*). |
| **7. Key Resources** | Aplikasi Web PHP 8.2 + PostgreSQL 15 di GCP (**17 tabel**, **36 file PHP**), Gudang Mini QC + alat uji elektronik/steam/printer label stiker QR, pool kardus bekas inbound, rekening QRIS GoPay Merchant, serta database *Product Passport*, *Chat*, & *Eco-Impact*. |
| **8. Key Partners** | Ekspedisi logistik (JNE, J&T, SiCepat, AnterAja, Pos Indonesia, GoSend/GrabExpress), GoPay Merchant QRIS, penyedia Cloud (GCP & GitHub Actions), komunitas kampus, *PC builder*, *hobbyist*, & *eco-influencer*. |
| **9. Cost Structure** | **Step-Fixed OpEx:** `Rp8.000.000/bln` (Bulan 1–7) naik menjadi `Rp11.500.000/bln` (Bulan 8–12 saat ekspansi tim QC & CS). **Variable Cost (`Rp12.500/tx`):** Operasional QC & uji fungsi, stiker segel QR & lakban (*kardus Rp0*), MDR QRIS, BI-FAST Seller, serta buffer Garansi 2×24 Jam, retur & CS. |

---

## 4. Empat Pilar Inovasi & Kepercayaan ThriftZone V2

### 4.1 Inovasi 1 — *Separate QC Lanes, Adaptive Rubric, Electronics Pre-Flight Checklist & QR Seal Sticker*
ThriftZone V2 memisahkan antrean gudang menjadi **Jalur Cepat** (`Fashion`, `Home & Living`, `Other`) dan **Jalur Khusus & Uji Fungsi** (`Electronics & PC`, `Hobbies & Collectibles`, `Sports & Outdoor`) di **`qc_dashboard.php`** dengan rubrik 4 pilar adaptif (`getQcRubric()`):
- **Pre-Flight Checklist Uji Elektronik:** Untuk kategori *Electronics & PC*, inspektor wajib menandai pengujian standar (`Tes Nyala / POST`, `Uji Port & Konektor`, `Cek Fisik & Kelengkapan Baut`, `Cek Suhu / Performa / Baterai`) yang otomatis digabungkan ke laporan QC pembeli di `item.php`.
- **Alasan Penolakan Terstruktur (`rejection_reason_code`):** Penolakan QC dicatat dengan kode baku (`DAMAGED_FUNCTION`, `COUNTERFEIT_SUSPECT`, `SEVERE_DEFECT`, `INCOMPLETE_PARTS`, `MISMATCH_DESCRIPTION`, `OTHER`) untuk memantau *QC Rejection Rate* dan kualitas pasokan Seller.
- **Stiker Segel QR Product Passport (`print_passport.php`):** Admin QC mencetak label stiker `100×60 mm` berisi logo ThriftZone, `asset_uid`, **Grade QC**, **Cycle #N**, keterangan *"Kemasan Daur Ulang — Zero-Waste Reused Box"*, dan **QR Code SVG ISO/IEC 18004** yang memindai langsung ke `/item.php?uid=<asset_uid>`.

### 4.2 Inovasi 2 — *Komisi Bertingkat Adil (18% / 13% / 9%) & Garansi Uji Fungsi 2×24 Jam*
- **Komisi Bertingkat Per Item (`calculateCommissionSplit()`):**
  - `< Rp300.000`: **18%** platform / **82%** seller
  - `Rp300.000 – Rp1.500.000` (inklusif): **13%** platform / **87%** seller
  - `> Rp1.500.000`: **9%** platform / **91%** seller
  Mendukung keranjang campuran lintas tier di `checkout.php` dan dilengkapi kalkulator simulasi real-time di `sell.php` & modal Re-Thrift.
- **Garansi Uji Fungsi 2×24 Jam & Alur Komplain Escrow:** Saat Admin menandai pesanan `Shipped`, sistem mencatat `shipped_at` dan batas garansi `warranty_expires_at` (`+48 jam`). Buyer dapat mengajukan komplain/retur dengan foto bukti (`dispute_status = 'OPEN'`, dana tetap `HELD`, penyelesaian diblokir) hingga Admin QC memutus **Refund** (barang retur otomatis masuk kembali ke antrean `IN_QC`) atau **Release** (escrow cair atomik ke Seller).

### 4.3 Inovasi 3 — *Eco-Impact Meter*, *Zero-Waste Reused Packaging* & *Digital Wardrobe 1-Click Re-Thrift*
- **Eco-Impact Meter & Reused Packaging:** Kredit CO₂ (kg), air (L), dan Eco Points otomatis untuk Buyer & Seller; kemasan bekas inbound dipakai ulang gratis (`Rp0`) hanya dengan stiker segel QR ThriftZone.
- **Pengingat Jual Ulang (`≥ 60 Hari`) & 1-Click Re-Thrift:** Setiap kartu `OWNED` di `wardrobe.php` menampilkan lama kepemilikan (hari) dan menampilkan ajakan halus untuk barang yang telah dimiliki `≥ 60 hari` agar diputar kembali ke siklus berikutnya (`Cycle #2+`) dengan **CAC pasokan Rp0**.

### 4.4 Inovasi 4 — *Trusted C2C Identity Layer & Live Startup KPI Dashboard*
- **Etalase Anti-Impersonasi & Pertumbuhan Organik (`profile.php`, `search.php`, `chat.php`):** Nama toko unik di level aplikasi & database (`uq_users_name_normalized`), tombol **Salin Link Etalase** satu klik untuk viralitas organik Seller, pencarian terpadu Barang + Toko, serta Chat Langsung bertaut produk.
- **Dashboard KPI Startup Live (`profile.php?tab=admin`):** Menampilkan 4 indikator kesehatan bisnis real-time dari PostgreSQL 15: **Blended AOV**, **Blended Take Rate (%)**, **QC Rejection Rate (%)**, dan **Re-Thrift Conversion (%)**.

---

## 5. Rencana Operasional & Arsitektur Sistem (Aspek Sistem)

### 5.1 Arsitektur Infrastruktur, Keamanan & Quality Assurance
- **Hosting & Kontainerisasi:** Google Cloud Platform (GCP) Compute Engine VM (`thriftzone-server`) menjalankan Docker Compose dengan 3 layanan terisolasi:
  - `nginx:1.27-alpine` — HTTPS TLS 1.2/1.3 Let's Encrypt, HSTS, *rate-limiting* login/register, `client_max_body_size 20M`, serta blokir eksekusi PHP di `uploads/`.
  - `app` (`php:8.2-apache`, **36 file PHP**) — ekstensi `pdo_pgsql`, `upload_max_filesize=12M`, proteksi Apache `uploads-security.conf`, validasi MIME berbasis `finfo`, kompresi foto Canvas sisi klien, serta generator QR SVG murni tanpa dependency eksternal.
  - `db` (`postgres:15-alpine`) — **17 tabel relasional** terindeks dengan *PDO Prepared Statements*, *row locking* (`FOR UPDATE`), constraint `chk_orders_dispute_status` tanpa mengubah CHECK constraint `orders.status`, dan indeks unik normalisasi nama toko.
- **CI/CD & Automated Verification:** GitHub Actions menjalankan `php -l` (**36/36 file PHP**), verifikasi idempotensi ganda `migration_v2_consignment.sql`, **149 automated unit & PostgreSQL 15 integration tests** (`tests/test_runner.php`), serta verifikasi Docker build.

---

## 6. Strategi Pemasaran & *Go-to-Market*

1. **Supply-First "Garage Sale Kampus & Komunitas Tech/Hobi":** Program drop-off kolektif *"Bersih Lemari & Upgrade Setup"* dengan daya tarik **komisi bertingkat mulai 9%** untuk komponen PC/gadget bernilai >Rp1,5 juta.
2. **Konten Organik Berbasis Bukti:** Reels/TikTok proses *Pre-Flight Test Elektronik* di Jalur Khusus, *Defect Pinpointing*, pencetakan *Stiker Segel QR Passport*, dan pengemasan *Reused Box*.
3. **Pertumbuhan Organik Berbasis Etalase Penjual:** Fitur **Salin Link Etalase** memudahkan Seller & kolektor membagikan toko unik ThriftZone mereka ke bio Instagram/TikTok/X.
4. **Closed-Loop Retention:** Pengingat otomatis `≥ 60 hari` di *Digital Wardrobe* dan *Eco-Level* mendorong konversi **1-Click Re-Thrift** tanpa biaya akuisisi pasokan baru.

---

## 7. Analisis Finansial & Proyeksi Keuangan (Aspek Ekonomi — Startup Baseline)

### 7.1 Unit Economics & Step-Fixed Break-Even Point

| Metrik Unit Economics | Nilai Startup Baseline | Catatan |
| :--- | :---: | :--- |
| **Blended AOV** | **Rp180.000** | Bauran 6 kategori MECE (Fashion, Electronics & PC, Collectibles, dll.) |
| **Komisi Bertingkat (Blended Take Rate)** | **15% (`Rp27.000`)** | 18% (`<Rp300rb`) · 13% (`Rp300rb–Rp1,5jt`) · 9% (`>Rp1,5jt`) |
| Payout Bersih Seller (Blended 85%) | Rp153.000 | Masuk `wallet_balance` Seller (82% / 87% / 91% per tier) |
| **Variable Cost (VC) per Transaksi** | **Rp12.500** | QC & Uji Fungsi Rp6.000 + Stiker QR/Lakban Rp1.200 + MDR QRIS Rp1.330 + BI-FAST Rp1.250 + Buffer Garansi 2×24j/Retur/CS Rp2.720 |
| **Contribution Margin (CM)** | **Rp14.500** | **CMR = 53,7%** (`Rp14.500 / Rp27.000`) |
| **Step-Fixed OpEx (Bulan 1–7)** | **Rp8.000.000 / bln** | **BEP = 552 tx / bulan** (GMV BEP Rp99,36 jt · Rev BEP Rp14,90 jt) |
| **Step-Fixed OpEx (Bulan 8–12)** | **Rp11.500.000 / bln** | Ekspansi tim QC Jalur Khusus & CS → **BEP = 794 tx / bulan** (GMV BEP Rp142,92 jt) |
| **Seed Capital Total** | **Rp55.000.000** | Termasuk **CAPEX Rp12.000.000** + Working Capital & Runway Buffer Rp43.000.000 |

### 7.2 Proyeksi Laba-Rugi & Arus Kas 12 Bulan (`CAPEX Awal = Rp12.000.000`, `Seed Capital = Rp55.000.000`)

| Bulan | Tx | GMV (Rp) | Net Revenue 15% (Rp) | VC (Rp) | Step-Fixed OpEx (Rp) | Laba/Rugi Ops (Rp) | Kas Kumulatif* (Rp) |
| :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **B1** | 100 | 18.000.000 | 2.700.000 | 1.250.000 | 8.000.000 | -6.550.000 | -18.550.000 |
| **B2** | 140 | 25.200.000 | 3.780.000 | 1.750.000 | 8.000.000 | -5.970.000 | -24.520.000 |
| **B3** | 190 | 34.200.000 | 5.130.000 | 2.375.000 | 8.000.000 | -5.245.000 | -29.765.000 |
| **B4** | 250 | 45.000.000 | 6.750.000 | 3.125.000 | 8.000.000 | -4.375.000 | -34.140.000 |
| **B5** | 320 | 57.600.000 | 8.640.000 | 4.000.000 | 8.000.000 | -3.360.000 | -37.500.000 |
| **B6** | 400 | 72.000.000 | 10.800.000 | 5.000.000 | 8.000.000 | -2.200.000 | -39.700.000 |
| **B7** | 500 | 90.000.000 | 13.500.000 | 6.250.000 | 8.000.000 | -750.000 | -40.450.000 |
| **B8** | 600 | 108.000.000 | 16.200.000 | 7.500.000 | 11.500.000 | -2.800.000 | -43.250.000 |
| **B9** | 720 | 129.600.000 | 19.440.000 | 9.000.000 | 11.500.000 | -1.060.000 | **-44.310.000** *(Peak Burn)* |
| **B10** | **810** | 145.800.000 | 21.870.000 | 10.125.000 | 11.500.000 | **+245.000** | -44.065.000 *(Ops Positif)* |
| **B11** | 890 | 160.200.000 | 24.030.000 | 11.125.000 | 11.500.000 | +1.405.000 | -42.660.000 |
| **B12** | 980 | 176.400.000 | 26.460.000 | 12.250.000 | 11.500.000 | **+2.710.000** | **-39.950.000** |
| **Total Y1** | **5.900** | **1.062.000.000** | **159.300.000** | **73.750.000** | **113.500.000** | **-27.950.000** | **-39.950.000** |

*\*Kas Kumulatif dimulai dari `-Rp12.000.000` (CAPEX Awal). Dengan Seed Capital `Rp55.000.000`, saldo kas minimum tetap positif (`+Rp10.690.000` di B9) dan akhir B12 tersisa `+Rp15.050.000`.*

- **Arus Kas Operasional Positif:** Tercapai pada **Bulan ke-10** (`810 tx`, melampaui BEP Fase 2 sebesar `794 tx/bln`).
- **Payback Period (Proyeksi Tahun ke-2):** Dengan pertumbuhan stabil menuju `1.060 → 1.600 tx/bln` (OpEx Tahun 2 `Rp14.500.000/bln`), akumulasi surplus operasional menutup penuh CAPEX & defisit Tahun 1 pada **Bulan ke-20–21** (`Bulan ke-20,3`).

---

## 8. Analisis SWOT & Manajemen Risiko

### 8.1 Analisis SWOT

| **Strengths (Kekuatan)** | **Weaknesses (Kelemahan)** |
| :--- | :--- |
| - **Jalur QC Terpisah (Cepat vs Khusus Uji Fungsi)** + *Pre-Flight Checklist Elektronik* + *Defect Pinpointing* + *Stiker Segel QR Passport*.<br>- **Komisi Bertingkat Adil (18% / 13% / 9%)** menarik pasokan *high-ticket* elektronik & hobi sekaligus menjaga margin.<br>- **Garansi Uji Fungsi 2×24 Jam** terintegrasi Escrow, nama toko anti-impersonasi, & kemasan *zero-waste* gratis.<br>- Sistem produksi teruji (Docker GCP, 17 tabel, 36 file PHP, CI/CD, 149 automated tests). | - Membutuhkan ketelitian & disiplin tim inspektor Jalur Khusus serta ruang penyimpanan fisik gudang saat volume melampaui 1.000 tx/bulan.<br>- Rekonsiliasi QRIS statis & pencairan saldo Seller masih bertumpu pada proses *maker–checker* Admin pada Tahun 1. |
| **Opportunities (Peluang)** | **Threats (Ancaman)** |
| - Pertumbuhan pasar *secondhand electronics*, *collectibles*, & *sustainable fashion* dengan AOV tinggi.<br>- Ekspansi micro-hub QC di kota kampus, kemitraan *trade-in*, dan otomasi *Dynamic QRIS + Disbursement API* di Tahun ke-2. | - Marketplace C2C besar dengan biaya komisi rendah tanpa kurasi QC.<br>- Potensi klaim komplain palsu atau kerusakan saat pengiriman ekspedisi jika dokumentasi foto/checklist QC tidak konsisten. |

### 8.2 Mitigasi Risiko Operasional & Teknis

| Risiko | Dampak | Mitigasi di Sistem ThriftZone V2 |
| :--- | :---: | :--- |
| **Barang elektronik/hobi gagal fungsi saat diterima Buyer** | Tinggi | Jalur Khusus + *Pre-Flight Checklist* wajib + **Garansi Uji Fungsi 2×24 Jam** (`warranty_expires_at`) + alur komplain Escrow & barang retur kembali ke `IN_QC`. |
| **Peniruan toko resmi / akun duplikat (*impersonation*)** | Tinggi | Indeks unik PostgreSQL (`uq_users_name_normalized`) + `validateDisplayName()` menolak duplikat, homoglyph Cyrillic, & kata otoritas. |
| **Bukti bayar QRIS palsu / double-withdraw Seller** | Tinggi | Kode unik 3 digit (`Rp1–Rp999`) + verifikasi Admin *maker–checker* + penguncian baris PostgreSQL `FOR UPDATE` pada seluruh mutasi saldo & escrow. |
| **Kualitas pasokan Seller buruk & tingkat retur tinggi** | Sedang | Pencatatan terstruktur `rejection_reason_code` dan pemantauan live **QC Rejection Rate (%)** di Dashboard KPI Startup. |
| **Bottleneck verifikasi manual saat >1.000 tx/bln** | Sedang | Arsitektur modular `api/payment.php` & `api/withdraw.php` siap beralih ke Payment Gateway Webhook & Disbursement API pada Tahun ke-2. |

---

## 9. Roadmap Pengembangan 3 Fase

| Fase | Timeline | Fokus Utama |
| :--- | :---: | :--- |
| **Fase 1 — MVP & Startup Alignment *(Selesai & Live)*** | Bulan 1–6 | Platform live di `https://thriftzone.duckdns.org` (**17 tabel PostgreSQL**, **36 file PHP**, **149 automated tests**): 6 kategori MECE, **Komisi Bertingkat 18%/13%/9%** + kalkulator real-time, **Garansi Uji Fungsi 2×24 Jam & Komplain Escrow**, **Jalur QC Cepat vs Khusus** + Checklist Elektronik + Alasan Penolakan Terstruktur, **Stiker Segel QR Passport** (`print_passport.php` & `item.php?uid=`), **Bagikan Etalase**, **Pengingat Re-Thrift ≥60 Hari**, & **Dashboard KPI Startup**. |
| **Fase 2 — Skala Menengah & Arus Kas Positif** | Bulan 7–12 | Ekspansi tim QC Jalur Khusus & CS (Step-Fixed OpEx Rp11,5 jt/bln), integrasi **Dynamic QRIS Payment Gateway (Midtrans/Xendit)** + **Disbursement API**, ongkir dinamis (Biteship/RajaOngkir), notifikasi WhatsApp otomatis, menuju operasional cash-flow positif di **Bulan ke-10** (`810+ tx/bln`). |
| **Fase 3 — Payback & Ekspansi Regional** | Bulan 13–24 | Pencapaian **Payback Period di Bulan ke-20–21**, pembukaan micro-hub QC regional (Bandung, Jakarta, Yogyakarta), program *Brand/Tech Trade-In*, serta pelaporan *ESG Impact Certificate* B2B. |
