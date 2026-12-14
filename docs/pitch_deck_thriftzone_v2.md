# PITCH DECK: THRIFTZONE V2
### *Materi Presentasi Client Pitch — Aspek Sistem & Aspek Ekonomi (Anti-Walltext · 12 Slide)*

> **Panduan Slide:** Masukkan bagian **`Tampilan Slide`** ke Canva/PowerPoint (maks. 30–45 kata per slide + screenshot/grafik). Gunakan **`Skrip Bicara`** sebagai narasi lisan (total durasi **±10–12 menit** termasuk Live Demo 3 menit).

---

## SLIDE 1 — Cover (*Opening Hook*)

### Tampilan Slide
- **Judul Besar:** **THRIFTZONE V2**
- **Subjudul:** *Managed Curated Garage Sale & Circular Preloved Ecosystem*
- **3 Angka Pembuka (Badge Besar):** `71,7% Contribution Margin` · `Payback Bulan ke-10` · `LIVE di thriftzone.duckdns.org`
- **Visual:** Mockup laptop + HP membuka beranda `thriftzone.duckdns.org` (tampilkan navbar rapi + 6 kategori MECE).

### Skrip Bicara *(25 detik)*
> *"Selamat pagi/siang Bapak/Ibu. Hari ini kami memperkenalkan **ThriftZone V2**—bukan sekadar marketplace barang bekas biasa, melainkan platform **Curated Garage Sale** yang menjamin kondisi setiap barang lewat Gudang QC adaptif, sistem Escrow aman, dan ekonomi sirkular. Sistemnya sudah live hari ini, dengan margin kontribusi 71,7% dan proyeksi balik modal di bulan ke-10."*

---

## SLIDE 2 — The Problem (*Kenapa Pasar Preloved Bocor?*)

### Tampilan Slide
- **Headline:** *Pasar Preloved Tumbuh Cepat, Tapi Terhambat Krisis Kepercayaan*
- **3 Kartu Masalah:**
  1. **Blind Buying** — Kondisi barang diklaim subjektif (*"90% mulus"*), tanpa standar QC lintas kategori.
  2. **Impersonation & Fraud** — Akun toko mudah dikloning; transfer langsung tanpa proteksi *escrow*.
  3. **Linear & Boros Kemasan** — Beli barang bekas tapi dikirim pakai plastik/kardus baru, lalu berhenti di lemari.

### Skrip Bicara *(35 detik)*
> *"Saat ini ada tiga gesekan terbesar di pasar barang bekas C2C. Pertama, pembeli seperti membeli kucing dalam karung—apalagi untuk barang bernilai tinggi seperti komponen PC atau koleksi hobi. Kedua, penipuan akun toko tiruan dan transfer fiktif masih marak. Ketiga, ironisnya banyak toko thrift masih memproduksi sampah kardus dan plastik baru, dan barang berhenti berputar setelah sekali dibeli."*

---

## SLIDE 3 — The Solution (*Curated Garage Sale Lintas 6 Kategori*)

### Tampilan Slide
- **Headline:** *Satu Platform Terkurasi untuk Semua Barang Layak Pakai*
- **6 Kategori MECE (Grid 2×3):** `Fashion` · `Electronics & PC` · `Home & Living` · `Hobbies & Collectibles` · `Sports & Outdoor` · `Other`
- **Alur 4 Langkah:** `Seller Titip Jual` → `Gudang QC Adaptif` → `Buyer Beli + Escrow` → `Auto Split 80/20 & Re-Thrift`

### Skrip Bicara *(35 detik)*
> *"ThriftZone V2 hadir dengan model **Managed Curated Garage Sale**. Cakupan kami bukan hanya pakaian, melainkan 6 kategori bebas tumpang tindih—mulai dari Fashion sampai komponen PC dan hobi. Seller cukup kirim barang ke Gudang QC kami; tim kami yang menginspeksi, menilai secara objektif, menyimpan dana lewat Escrow, hingga mengurus pengemasan ke pembeli."*

---

## SLIDE 4 — [ASPEK SISTEM · INOVASI 1] *Adaptive QC Rubric & Defect Pinpointing*

### Tampilan Slide
- **Headline:** *Setiap Kategori Dinilai dengan Standar QC yang Tepat*
- **Kiri:** Screenshot `qc_dashboard.php` saat menginspeksi *Motherboard ASUS ROG* dengan pin cacat #1 (*Baut Hilang / Longgar*).
- **Kanan (Tabel Ringkas):**

| Kategori | Fokus Pilar QC (0–100 → Grade S/A/B/C) | Dimensi cm |
| :--- | :--- | :---: |
| **Fashion** | Warna, Jahitan, Noda, Tag | Tampil |
| **Electronics & PC** | Bodi, **Tes Fungsi**, **Port/Pin**, Kelengkapan | Otomatis Hilang |
| **Hobbies / Home / Sport** | Cat/Sendi, Kekokohan, Kebersihan, Part | Adaptif |

- **Callout:** **Defect Pinpointing** — Titik cacat ditandai langsung pada koordinat foto produk (pembeli bisa klik sebelum beli).

### Skrip Bicara *(45 detik)*
> *"Masuk ke **Aspek Sistem**, inilah inovasi utama kami: **Adaptive Category-Based QC Engine**. Sistem otomatis mengganti rubrik penilaian dan daftar cacat sesuai kategori. Untuk pakaian, kami menilai jahitan dan ukuran sentimeter aktual; namun saat memeriksa motherboard PC seperti di layar, sistem otomatis beralih ke pilar **Tes Fungsi & Performa**, **Port & Konektor**, serta pin cacat seperti **Baut Longgar**. Hasilnya tampil identik di halaman pembeli agar tidak ada kejutan saat paket tiba."*

---

## SLIDE 5 — [ASPEK SISTEM · KEPERCAYAAN] *Anti-Impersonation & Direct Chat*

### Tampilan Slide
- **Headline:** *Bebas Salah Toko & Komunikasi Langsung Sebelum Beli*
- **3 Kartu Fitur:**
  1. **Nama Toko Unik Anti-Kloning:** Indeks unik DB (*abaikan spasi/kapital*), blokir huruf mirip Cyrillic & kata *"Official / Admin / Resmi"*.
  2. **Pencarian Terpadu & Etalase Publik:** Cari **Barang** sekaligus **Toko/Profil** (`search.php` → `profile.php?id=...`) tanpa bocor data privat.
  3. **Direct Seller Chat Bertaut Produk:** Tanya kondisi langsung dari halaman barang + *quick chips* + notifikasi *unread* live.

### Skrip Bicara *(40 detik)*
> *"Untuk memutus penipuan akun tiruan, kami mengunci keunikan nama toko langsung di level database PostgreSQL—bahkan trik spasi, huruf besar-kecil, huruf Cyrillic penyamar, maupun kata 'Official' otomatis ditolak untuk member biasa. Pembeli juga bisa mencari toko secara langsung, melihat etalase publik penjual, dan langsung **Chat Penjual** dengan kartu produk tertaut sebelum checkout."*

---

## SLIDE 6 — [ASPEK SISTEM · INOVASI 2 & 3] *Zero-Waste Packaging & 1-Click Re-Thrift*

### Tampilan Slide
- **Headline:** *Ekonomi Sirkular Nyata — Dari Kemasan Hingga Jual Ulang 1 Klik*
- **Diagram Siklus:** `Paket Inbound (+1 Reused Box)` → `Checkout Buyer (Rp0)` → `Selesai (Eco-Impact CO₂ & Air)` → `Digital Wardrobe (Product Passport)` → `1-Click Re-Thrift (Cycle #2 · CAC Rp0)`
- **3 Poin Kunci:**
  - **Rp0 Kemasan Baru:** 100% pakai ulang kardus inbound + stiker segel ThriftZone.
  - **Eco-Impact Meter:** Catat CO₂ & air otomatis (Electronics & PC = **18,5 kg CO₂** *e-waste avoided*).
  - **Product Passport:** Kloning listing lama dalam 1 klik untuk siklus jual ulang.

### Skrip Bicara *(40 detik)*
> *"Di sisi keberlanjutan, kami tidak membeli kardus baru dari pabrik. Kardus bekas kiriman Seller otomatis masuk stok gudang dan dipakai ulang gratis untuk pembeli hanya dengan stiker segel ThriftZone. Setelah pesanan selesai, pembeli dan penjual otomatis mendapat kredit **Eco-Impact Meter**, dan barang masuk ke **Digital Wardrobe**—siap dijual kembali dalam **1 klik**."*

---

## SLIDE 7 — [ASPEK SISTEM · ARSITEKTUR] *Cloud-Native, Aman & Siap Scale*

### Tampilan Slide
- **Headline:** *Arsitektur Produksi Teruji dengan Kontrol Keuangan Zero-API-Fee*
- **Kiri — Stack Produksi (GCP Docker Compose):**
  - **Nginx 1.27:** HTTPS Let's Encrypt, HSTS, *rate-limit*, blokir PHP di `uploads/`.
  - **PHP 8.2 + PostgreSQL 15:** **17 tabel**, *PDO Prepared Statements*, *row locking* `FOR UPDATE`.
  - **CI/CD GitHub Actions:** `35/35` lint · **92** automated tests · **68** HTTP E2E checks · Auto-Deploy.
- **Kanan — Kontrol Uang Tanpa Biaya API Awal:**
  - **Masuk:** QRIS GoPay Merchant + **Kode Unik 3 Digit** + Upload Bukti + Verifikasi Admin.
  - **Tahan:** **Escrow (`HELD`)** → Selesai → **80% Wallet Seller / 20% Platform**.
  - **Keluar:** Request Withdraw atomik (`FOR UPDATE`) → Admin transfer BI-FAST.

### Skrip Bicara *(45 detik)*
> *"Seluruh sistem ini bukan prototipe lokal, melainkan sudah live di Google Cloud dengan 3 kontainer Docker, 17 tabel PostgreSQL 15, dan 92 pengujian otomatis di CI/CD. Untuk menjaga efisiensi kas tahap awal, verifikasi pembayaran menggunakan QRIS resmi GoPay Merchant dengan kode unik 3 digit dan kontrol maker–checker Admin, dilengkapi penguncian transaksi `FOR UPDATE` untuk mencegah double-withdraw—dan arsitekturnya siap langsung disambungkan ke API Midtrans/Xendit saat volume menembus 1.000 transaksi per bulan."*

---

## SLIDE 8 — Live Demo *(3 Menit Walkthrough di `thriftzone.duckdns.org`)*

### Tampilan Slide
- **Headline:** *Live Demo: Dari Pencarian Hingga Ekonomi Sirkular*
- **5 Titik Demo:**
  1. **Cari Toko & Barang** (`search.php`)
  2. **Halaman Produk** — Klik *Defect Pin* & lihat *Rubrik QC Adaptif* (`item.php`)
  3. **Chat Penjual** — Klik *Tanya Kondisi* bertaut produk (`chat.php`)
  4. **Checkout & QRIS 3 Digit** — Auto-fill alamat + *Reused Box Rp0* (`checkout.php` → `payment.php`)
  5. **Profil & Panel Admin** — Dropdown Profil → *Jualan Saya*, *QC Hub*, *Order Hub*, & *Wardrobe*

### Skrip Bicara *(Tips Demo)*
> Siapkan 2 jendela browser sebelum presentasi: Window 1 login sebagai **Member**, Window 2 (Incognito) login sebagai **Admin (`admintz@thriftzone.id`)** agar demo mengalir mulus tanpa jeda login-logout.

---

## SLIDE 9 — [ASPEK EKONOMI · UNIT ECONOMICS] *Margin Tinggi, BEP Rendah*

### Tampilan Slide
- **Headline:** *Setiap Transaksi Menghasilkan Contribution Margin 71,7%*

| Gross Revenue (20%) | Variable Cost / Tx | Contribution Margin | Break-Even Point |
| :---: | :---: | :---: | :---: |
| **Rp30.000** | **Rp8.500** | **Rp21.500 (71,7%)** | **354 tx / bln** *(~12 tx/hari)* |

- **Fixed Cost:** Rp7,6 jt/bln *(Cloud GCP, Mini Gudang QC, Tim Ops, Marketing)*.
- **Dampak Reused Packaging:** Biaya kemasan Rp3.500 → Rp1.000 → **BEP turun dari 400 ke 354 tx/bln** & hemat **Rp15,2 jt/tahun**.

### Skrip Bicara *(45 detik)*
> *"Beralih ke **Aspek Ekonomi**. Dengan rata-rata nilai pesanan konservatif Rp150.000 dan komisi layanan 20%, kami meraih Rp30.000 per transaksi. Setelah dikurangi seluruh biaya variabel Rp8.500—termasuk QC, stiker, MDR QRIS, dan BI-FAST—**Contribution Margin kami Rp21.500 atau 71,7%**. Kebijakan memakai ulang kardus bekas langsung memangkas titik impas dari 400 menjadi hanya **354 transaksi per bulan**, atau sekitar 12 paket per hari."*

---

## SLIDE 10 — [ASPEK EKONOMI · PROYEKSI 12 BULAN] *Profit Bulan ke-6, Balik Modal Bulan ke-10*

### Tampilan Slide
- **Headline:** *Modal Awal Rp24,35 Juta Menghasilkan ROI 163% di Tahun Pertama*
- **Visual Utama:** Grafik garis Arus Kas Kumulatif M0 (`-Rp10 jt`) → titik terendah B5 (`-Rp24,35 jt`) → menembus positif di B10 (`+Rp3,87 jt`) → berakhir di B12 (`+Rp29,74 jt`).
- **4 Angka Kunci (Skenario Moderat · 6.090 Tx Tahun 1):**
  - **Seed Capital:** **Rp24,35 Juta** *(CAPEX Rp10 jt + Runway B1–B5 Rp14,35 jt)*
  - **Profit Pertama:** **Bulan ke-6** (`420 tx`, `+Rp1,43 jt`)
  - **Payback Period:** **9,61 Bulan** *(Bulan ke-10)*
  - **Laba Tahun 1:** **Rp39,74 Juta** *(GMV Rp913,5 jt · Revenue Rp182,7 jt · **ROI 163,2%**)*

### Skrip Bicara *(45 detik)*
> *"Grafik ini menunjukkan arus kas kumulatif Tahun Pertama dengan pertumbuhan moderat dari 120 ke 1.000 transaksi per bulan. Puncak kebutuhan kas berada di Bulan ke-5 sebesar **Rp24,35 juta**—sudah termasuk belanja alat QC Rp10 juta. Mulai **Bulan ke-6** operasi mencetak laba, modal kembali penuh di **Bulan ke-10**, dan Tahun 1 ditutup dengan laba operasional **Rp39,74 juta** atau **ROI 163%**."*

---

## SLIDE 11 — [ASPEK EKONOMI · GROWTH & ESG] *Mesin Pertumbuhan Sirkular*

### Tampilan Slide
- **Headline:** *Dua Pengungkit Profit Jangka Panjang + Dampak Lingkungan Terukur*
- **3 Kartu Angka Besar:**
  1. **1-Click Re-Thrift (3 Siklus / Aset):** **2,57×** Gross Revenue (`Rp102,9rb`) & **3,78×** Net Kontribusi setelah CAC (`Rp62,4rb`).
  2. **Garage Sale Upside (*Electronics & PC*):** AOV Rp185rb (`1.400 tx`) → Laba Bulan ke-12 **Rp32,3 jt/bln** (*Net Margin 62,4%*).
  3. **Dampak ESG Tahun 1:** **52,3+ ton CO₂** · **17,2 juta liter air** · **6.090 kemasan** didaur ulang.

### Skrip Bicara *(40 detik)*
> *"Yang membedakan ekonomi ThriftZone dengan marketplace biasa adalah dua pengungkit ini. Pertama, **1-Click Re-Thrift** melipatgandakan kontribusi bersih satu barang hingga **3,78 kali** tanpa biaya iklan ulang. Kedua, ekspansi ke *Curated Garage Sale* seperti komponen PC mendorong AOV jauh di atas baseline Rp150.000 sekaligus menggandakan dampak penghematan karbon melalui pencegahan limbah elektronik."*

---

## SLIDE 12 — Roadmap & Client Call-to-Action (*Closing*)

### Tampilan Slide
- **Headline:** *Siap Tumbuh Bersama Mitra — Dari Pilot Kampus ke Skala Nasional*
- **3 Fase Singkat:**
  - **Fase 1 — Live Sekarang (B1–B4):** Platform aktif di GCP (17 tabel, Adaptive QC, Chat, Anti-Impersonasi) · Pilot kampus & komunitas.
  - **Fase 2 — Otomasi (B5–B9):** Dynamic QRIS & Disbursement API (Midtrans/Xendit) + Ongkir otomatis (Biteship) + Notifikasi WA.
  - **Fase 3 — Ekspansi (B10–B18):** 3 Micro-Hub QC (Bandung, Jakarta, Yogyakarta) · *Tiered Commission* untuk elektronik *high-ticket* · *Brand Trade-In*.
- **The Ask:** **Seed Capital Rp25 Juta** *(atau Kemitraan Pilot Drop-Box Kampus/Komunitas)* · Coba langsung: `https://thriftzone.duckdns.org`

### Skrip Bicara *(30 detik)*
> *"Produk kami sudah selesai dibangun, teruji otomatis, dan berjalan live hari ini. Kami mengundang Bapak/Ibu untuk bermitra—baik melalui dukungan modal awal **Rp25 juta** maupun kolaborasi pilot *drop-off* komunitas—untuk membawa standar baru *Curated Garage Sale* yang terpercaya dan berkelanjutan di Indonesia. Terima kasih, kami siap berdiskusi."*

---

## Bonus: Cheatsheet Q&A Client & Dosen *(Jawaban Cepat 15 Detik)*

| Pertanyaan yang Sering Muncul | Jawaban Tajam (POV Pitching) |
| :--- | :--- |
| **"Komisi 20% bukannya tinggi dibanding marketplace biasa?"** | *"Marketplace biasa tidak menyediakan inspeksi fisik, tes fungsi, grading objektif, defect pinpointing, dan kemasan gratis. Seller kami tinggal kirim—tidak perlu melayani retur atau dikomplain—sehingga barang lolos QC justru bisa dijual dengan harga & kepercayaan lebih tinggi."* |
| **"Bagaimana kalau barang elektronik ternyata rusak saat sampai?"** | *"Pertama, ada rubrik QC khusus Electronics (Tes Fungsi & Port) + Defect Pins sebelum barang tayang. Kedua, pembeli bisa Chat Penjual sebelum checkout. Ketiga, dana ditahan di **Escrow** dan baru cair ke Seller setelah pembeli menekan **Pesanan Selesai**."* |
| **"Verifikasi QRIS manual tidak akan bikin macet kalau order ramai?"** | *"Di tahap awal (<1.000 tx/bln), kode unik 3 digit membuat pencocokan mutasi <30 detik/order tanpa biaya bulanan API. Saat volume mendekati 1.000 tx/bln, `api/payment.php` & `api/withdraw.php` siap langsung disambungkan ke webhook Midtrans/Xendit di Fase 2 tanpa ubah database."* |
| **"Bagaimana mencegah penipu meniru nama toko resmi atau toko besar?"** | *"Kami kunci di dua lapis: validasi aplikasi dan indeks unik PostgreSQL yang mengabaikan spasi/tanda baca/kapitalisasi, menolak huruf penyamar Cyrillic, serta memblokir kata 'ThriftZone', 'Official', 'Resmi', dan 'Admin' bagi akun member."* |
| **"Kalau pakai kardus bekas, apakah tidak terlihat kurang rapi?"** | *"Tim QC hanya memilih kardus bekas inbound yang masih kokoh dan bersih, lalu menyegelnya dengan **stiker branding & segel ThriftZone**. Bagi Gen-Z yang eco-conscious, kemasan zero-waste justru menjadi cerita merek sekaligus menghemat Rp15,2 juta/tahun."* |
