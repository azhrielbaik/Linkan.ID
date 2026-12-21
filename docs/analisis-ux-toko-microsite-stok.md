# Analisis Sistem & Rekomendasi UI/UX: Toko, Microsite, dan Pengaturan Stok (Linkan.ID)

> **Konteks:** Analisis arsitektur dan UI/UX secara *read-only* terhadap repositori `Linkan.ID` untuk mengatasi tumpang tindih pengelolaan produk antara halaman **Toko** (`/admin/digital-products`) dan **Microsite** (`/admin/microsites`), serta merancang alur pengaturan **stok** yang aman dan mudah digunakan.

---

## 1. Diagnosis Masalah Saat Ini

Di backend, Linkan.ID sebenarnya sudah menggunakan **satu tabel master** (`digital_products`), sementara Microsite hanya menyimpan **daftar referensi** di `appearances.blocks_order` dengan format `digitalproduct_{id}`.

Masalah kebingungan muncul karena **lapisan UI dan controller-nya bertindak seolah ada dua tempat terpisah yang sama-sama berkuasa atas data produk**:

1. **Dua form edit untuk 1 data master yang tidak sinkron:**
   - **Toko** (`resources/views/admin_seller/features/digital-products/partials/_step1-details.blade.php`, `_step2-pricing.blade.php`):
     - Belum memiliki input **stok** di UI (padahal `DigitalProductController.php` baris 67–68 sudah membaca `has_quantity_limit` & `quantity`).
     - Menggunakan `sale_price` & `pay_what_want` (bukan `pricing_type`).
     - Belum memiliki pengaturan jadwal tayang (`is_scheduled`, `start_time`, `end_time`).
   - **Microsite** (`resources/views/admin_seller/features/microsites/partials/_dp-wizard.blade.php`, `DigitalProductElementController.php` baris 45–64):
     - Memiliki input **stok** (`dpQtyLimitType` & `dpMaxQty`), `pricing_type` (`fixed`/`pwyw`), `quantity_min`, dan jadwal (`is_scheduled`).
     - **Selalu mengirim `sale_price => null`** saat update, sehingga mengedit produk dari Microsite berisiko menghapus harga diskon Toko secara diam-diam.
2. **Istilah dan dampak aksi belum jelas:**
   - Di editor Microsite, tombol **Edit** mengubah *data master* (berdampak ke Toko & microsite lain), sedangkan tombol **Hapus** di blok hanya melepas *pin* via `MicrositeElementManager::destroyDigitalProduct()`.
   - Penjual tidak diberi penanda visual apakah sebuah aksi bersifat *lokal di microsite ini* atau *global ke semua tempat*.
3. **Stok tidak tampil merata:**
   - Picker *"Pilih dari Toko"* (`MicrositeController.php` baris 127–152) dan kartu grid Toko (`resources/views/admin_seller/features/digital-products/index.blade.php`) belum menampilkan sisa stok sama sekali.

---

## 2. Rekomendasi Arsitektur: Pisahkan Peran "Gudang" vs "Etalase"

Gunakan prinsip **Single Source of Truth**:

> **Toko = Gudang / Master Data Produk** (sumber kebenaran tunggal untuk detail, file, harga, diskon, dan stok)  
> **Microsite = Etalase / Kurasi Tampilan** (hanya memilih produk mana yang dipajang, urutan, dan visibilitas di halaman tersebut)

```mermaid
flowchart LR
    subgraph Master["Toko (Master Data / Gudang)"]
        P["digital_products\n(judul, deskripsi, media,\nharga, diskon, file, jadwal, stok)"]
        L["product_stock_logs\n(opsional: riwayat stok)"]
        S["Modal Atur Stok\n(Delta Atomik: + / - / =)"]
    end

    subgraph Etalase["Microsite (Etalase / Kurasi)"]
        M1["Microsite A\n(urutan & visibilitas)"]
        M2["Microsite B\n(urutan & visibilitas)"]
    end

    P --> M1
    P --> M2
    S -->|"DB::transaction + lockForUpdate"| P
    S --> L
```

### Pembagian Tanggung Jawab

| Aspek | Diatur di **Toko** (Master) | Diatur di **Microsite** (Etalase) |
|---|---|---|
| Judul, deskripsi, foto, file/link deliverable | **Ya (sumber utama)** | Read-only + tombol *"Edit di Toko"* (atau buka modal form **tunggal** yang sama) |
| Harga, harga coret/diskon, PWYW | **Ya** | Ditampilkan sebagai ringkasan |
| Jadwal tayang produk | **Ya** (atau opsional per etalase) | Ditampilkan statusnya (*Aktif / Terjadwal / Berakhir*) |
| **Stok produk** | **Ya (panel utama + riwayat)** | **Tampilkan stok saat ini (live)** + tombol cepat **"Atur Stok"** (modal yang sama) |
| Urutan blok (drag & drop) | Tidak | **Ya** |
| Lepas / sembunyikan dari halaman ini | Tidak | **Ya ("Lepas dari Microsite" ≠ hapus produk dari Toko)** |

### Alur "Tambah Produk" di Microsite Agar Tidak Tumpang Tindih

- Jadikan **"Pilih dari Toko"** sebagai **tab/opsi default** di modal Microsite, lengkap dengan pencarian, harga, **badge stok saat ini**, dan status *"Sudah dipajang"*.
- Untuk opsi **"Buat Produk Baru"**, beri keterangan eksplisit:
  > *"Produk baru akan otomatis tersimpan di Toko dan langsung dipasang ke microsite ini."*
  Gunakan **satu komponen form/endpoint yang sama** dengan Toko (bukan dua skema berbeda) agar tidak ada field yang hilang atau tertimpa.
- Untuk tombol **Edit** di blok produk Microsite, beri notice jelas:
  > *"Perubahan detail/stok berlaku di Toko dan semua microsite yang menampilkan produk ini."*
  Tambahkan badge informasi seperti `Dipakai di 2 microsite` jika jumlahnya > 1.

---

## 3. Rekomendasi Pengaturan Stok: Cara & Peletakan UI/UX

### A. Apakah di manajemen Microsite perlu menampilkan stok saat ini?

**Ya, wajib tampil** — penjual yang sedang merapikan etalase perlu langsung melihat apakah produk yang dipajang masih tersedia, menipis, atau sudah habis.

### B. Hindari Input "Timpa Angka" (*Overwrite*) — Gunakan Penyesuaian Stok (*Delta*)

Saat ini di `public/js/admin/digital-product-wizard.js` baris 916–921 (`updateDpStockLabel`), label berubah menjadi `"Stok Saat Ini (Qty):"` dengan satu input angka yang menimpa langsung nilai stok. Pola ini rawan **lost update / race condition**:

1. Penjual membuka form saat stok = **10**.
2. Sambil penjual mengedit deskripsi, ada pembeli checkout **2** (stok asli di DB berubah menjadi **8**).
3. Penjual klik Simpan → stok tertimpa kembali menjadi **10** (berisiko *oversell* 2 unit).

Padahal di `app/Services/CheckoutService.php` (baris 150–154 & 246–249), pengurangan transaksi sudah aman menggunakan `lockForUpdate()`.

**Solusi: Pisahkan aksi "Edit Info Produk" dari "Atur Stok"**, lalu buat satu endpoint atomik khusus (misal `POST /admin/digital-products/{id}/adjust-stock`) yang:

- Dijalankan dalam `DB::transaction` dengan `lockForUpdate()`.
- Mendukung 3 mode eksplisit:
  1. **Tambah Stok (`+`)** → *atomic increment* (untuk restock).
  2. **Kurangi Stok (`-`)** → *atomic decrement* dengan batas bawah `0` (untuk barang rusak / terjual di luar platform).
  3. **Stok Opname / Set Angka (`=`)** → hanya untuk menyamakan stok fisik, disertai konfirmasi ringan.
- Menyimpan catatan riwayat (opsional namun direkomendasikan) pada tabel `product_stock_logs`:
  - `product_id`, `actor_id`, `type` (`increment` | `decrement` | `set` | `sale`), `delta`, `before_qty`, `after_qty`, `reason`, `created_at`.

### C. Peletakan & Tata Letak UI (Wireframe)

#### 1. Halaman Toko (`/admin/digital-products` — Grid Kartu)

Letakkan **badge stok ringkas** di atas gambar atau di bawah harga, lengkap dengan tombol cepat:

```text
┌───────────────────────────┐
│ [Stok: 12]           [🗑] │  ← Hijau: >5 | Kuning: 1-5 ("Menipis") | Merah: 0 ("Habis") | Abu: ∞
│       Foto Produk         │
│                      [✎]  │
├───────────────────────────┤
│ Template Notion Planner   │
│ Rp 49.000      [2 MS]*    │  ← Penanda kecil: dipasang di 2 microsite
│ [📦 Atur Stok]  [Detail]  │
└───────────────────────────┘
```

#### 2. Manajemen Microsite (`/admin/microsites?mode=edit` — Blok Produk)

Tampilkan status stok **langsung di baris header blok** (tanpa perlu membuka *Detail* terlebih dahulu):

```text
┌───────────────────────────────────────────────────────────────────────┐
│ ⋮⋮  [📦]  Template Notion Planner       [Stok: 12]  [Aktif ●━] [🗑] [⋮]│
└───────────────────────────────────────────────────────────────────────┘
  Saat dibuka (Expand):
  ┌───────────────────────────────────────────────────────────────────┐
  │ ⓘ Produk ini berasal dari Toko · Dipasang di 2 microsite         │
  │ Harga: Rp 49.000    Pengiriman: File Upload    Stok: 12 pcs      │
  │                                                                   │
  │ [ 📦 Atur Stok ]   [ ✎ Edit di Toko ]   [ ⛓ Lepas dari halaman ] │
  └───────────────────────────────────────────────────────────────────┘
```

> Ganti ikon/tooltip tempat sampah di blok Microsite menjadi **"Lepas dari Microsite"** agar tidak dikira menghapus produk dari Toko.

#### 3. Picker "Pilih dari Toko" (Saat Tambah Produk ke Microsite)

Tambahkan badge stok di bawah harga agar penjual tidak salah memajang produk yang sedang habis:

```text
[img]  Template Notion Planner                  [+ Tambah]
       Rp 49.000 · Stok: 12 pcs
[img]  Ebook Copywriting                        [+ Tambah]
       Rp 75.000 · Stok: Habis (merah)
[img]  Preset Lightroom                         [Sudah ada]
       Rp 29.000 · ∞ Tak Terbatas
```

#### 4. Modal / Drawer Ringkas "Atur Stok" (1 Komponen Dipakai di Toko & Microsite)

```text
┌─────────────────────────────────────────┐
│ Atur Stok · Template Notion Planner     │
│ Mode: (•) Terbatas   ( ) Tak Terbatas   │
├─────────────────────────────────────────┤
│ Stok saat ini:  12 pcs                  │
│                                         │
│ [ + Tambah ]  [ - Kurangi ]  [ = Set ]  │  ← Segmented tab
│                                         │
│ Jumlah:  [ - ]   [  5  ]   [ + ]        │
│ Preview: 12  →  17 pcs  (+5)            │
│                                         │
│ Catatan (opsional):                     │
│ [ Restock batch 2 / koreksi / dll... ]  │
├─────────────────────────────────────────┤
│                 [ Batal ] [ Simpan Stok]│
└─────────────────────────────────────────┘
```

**Keunggulan desain ini:**
- **Cepat:** penjual cukup 2–3 klik tanpa masuk wizard 3 langkah.
- **Jelas:** preview langsung (`12 → 17 pcs`) mengurangi salah input.
- **Aman:** berbasis *increment/decrement* atomik sehingga tidak menimpa transaksi yang baru masuk.

---

## 4. Temuan Risiko Kode Saat Ini

Temuan berdasarkan inspeksi langsung kode sumber (perlu ditangani lebih dulu):

| Prioritas | Area | Lokasi | Temuan |
|---|---|---|---|
| **Kritis** | Hapus Microsite | `app/Http/Controllers/MicrositeController.php` (baris 206–232) | `destroy()` memanggil `$product->delete()` dan **menghapus file media serta deliverable dari storage** untuk setiap produk di `blocks_order`, padahal produk tersebut bisa jadi milik Toko atau terpasang di microsite lain. Seharusnya cukup menghapus record `Appearance`. |
| **Tinggi** | Reset Diskon | `app/Http/Controllers/AdminSeller/Microsite/DigitalProductElementController.php` (baris 49) | `sale_price` selalu di-hardcode `null`, sehingga mengedit produk dari Microsite akan menghapus harga diskon Toko. |
| **Sedang** | Validasi Stok | `app/Http/Requests/UpdateDigitalProductRequest.php` (baris 34) vs `DigitalProductElementController.php` (baris 27) | `UpdateDigitalProductRequest` mewajibkan `quantity => 'nullable|integer|min:1'` (menolak angka `0` saat stok habis), sedangkan controller Microsite mengizinkan `min:0`. |
| **Sedang** | Badge Stok Hardcode | `resources/views/admin_seller/features/digital-products/show.blade.php` (baris 39) & `resources/views/public/product-detail.blade.php` (baris 688) | Badge `<span class="tag-stock">In Stock</span>` masih di-hardcode meskipun bagian bawah `product-detail.blade.php` (baris 728–734) sudah dinamis. |
| **Sedang** | Toggle Visibilitas | `app/Http/Controllers/AdminSeller/Microsite/ElementVisibilityController.php` (baris 20) & `resources/views/components/microsite/blocks/digital-product.blade.php` (baris 26–31) | Validator hanya mengizinkan `in:image,divider,text,video,social`, padahal blok produk menampilkan toggle `js-toggle-visibility`. *(Heuristik: pastikan apakah toggle ini intended untuk sembunyikan per-microsite atau nonaktif global di Toko.)* |
| **Sedang** | Skema Deliverable | `_step1-details.blade.php` vs `_dp-wizard.blade.php` | Toko memakai `upload, dropbox, gdrive, other` (`.pdf, .zip, .rar`), sedangkan Microsite memakai `upload, gdrive, external` (`.jpg, .jpeg, .png, .pdf, .doc, .docx`). |

---

## 5. Urutan Langkah Implementasi yang Disarankan

### Fase 1 — Amankan Data & Sinkronisasi (*Quick Win*)
- Perbaiki `MicrositeController::destroy()` agar tidak menghapus master produk maupun file storage-nya.
- Jangan reset `sale_price` menjadi `null` pada `DigitalProductElementController::store()`.
- Ganti badge `In Stock` yang di-hardcode di halaman detail admin & publik agar mengikuti status stok dinamis.
- Samakan validasi stok (`min:0`) dan opsi/ekstensi file deliverable antara Toko dan Microsite.
- Perjelas label tombol/tooltip *"Lepas dari Microsite"* dan tambahkan peringatan bahwa edit produk bersifat global.

### Fase 2 — Satukan UX & Stok Atomik
- Buat endpoint atomik `POST /admin/digital-products/{id}/adjust-stock` (`DB::transaction` + `lockForUpdate()`) dengan mode **Tambah (`+`)**, **Kurangi (`-`)**, dan **Set Opname (`=`)**.
- Bangun satu komponen **Modal "Atur Stok"** yang dapat dipanggil dari **Toko** maupun **Microsite**.
- Tambahkan badge status stok di:
  - Grid produk **Toko**
  - Header blok produk **Microsite**
  - Picker **"Pilih dari Toko"** di wizard Microsite
- Tambahkan input stok pada form **Toko** (atau arahkan manajemen stok melalui modal khusus agar tidak rawan *overwrite*).

### Fase 3 — Opsional (Skala Multi-Microsite & Audit)
- Buat tabel `product_stock_logs` untuk mencatat riwayat masuk/keluar/koreksi stok beserta aktor & alasannya, dan tampilkan tab **Riwayat Stok** di halaman detail produk.
- Pindahkan referensi produk di `appearances.blocks_order` ke tabel pivot (misal `appearance_product` dengan kolom `is_visible`, `sort_order`), sehingga penjual dapat menyembunyikan produk di Microsite A tanpa memengaruhi Microsite B maupun Toko.
