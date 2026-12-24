# Analisis Sistem & Rekomendasi UI/UX: Toko, Microsite, dan Pengaturan Stok (Linkan.ID)

> **Konteks:** Dokumen analisis arsitektur sistem dan rekomendasi UI/UX (*read-only* terhadap kode sumber) untuk repositori **Linkan.ID**. Membahas cara menghindari tumpang tindih pengelolaan produk antara halaman **Toko** (`/admin/digital-products`) dan **Microsite** (`/admin/microsites`), serta tata cara dan peletakan pengaturan **stok** yang paling aman, cepat, dan mudah dipahami penjual.
>
> **Status kode sumber saat analisis:** Fitur pengurangan/penambahan stok atomik (*delta* `+ / -`) **sudah sebagian diimplementasikan** di wizard Microsite dan layanan backend, namun arsitektur antar halaman Toko ↔ Microsite masih belum seimbang dan menyimpan beberapa risiko kehilangan data secara diam-diam.

---

## 1. Ringkasan Eksekutif: Apa yang Sudah Bagus & Apa yang Masih Bermasalah

### Sudah Ada di Kode Saat Ini

- **Satu tabel master (`digital_products`)**: Microsite tidak menduplikasi produk; `appearances.blocks_order` hanya menyimpan daftar referensi `digitalproduct_{id}` (`app/Models/Appearance.php`, baris 136–157).
- **Penyesuaian stok atomik di backend**: `DigitalProductService::applyStockAdjustment()` (`app/Services/AdminSeller/DigitalProductService.php`, baris 256–308) sudah memakai `DB::transaction` + `lockForUpdate()`, mencegah nilai minus, menolak overwrite langsung saat edit dari Microsite, dan menghapus status baca notifikasi `oos_{id}` saat restock dari `0` ke `> 0`.
- **UI penyesuaian stok (`Tambah / Kurangi`) di wizard Microsite**: `_dp-wizard.blade.php` (baris 318–377) sudah memiliki tampilan **Stok Saat Ini → Stok Akhir**, tombol mode **Tambah Stok / Kurangi Stok**, stepper `- / +`, *quick pills*, dan validasi angka saja.
- **Tampilan stok publik & notifikasi stok habis**: `digital-product-view.blade.php` sudah menampilkan sisa stok & status `Stok Habis`, `CheckoutService.php` sudah memakai `lockForUpdate()`, dan `DashboardService.php` (baris 339–400) sudah membuat notifikasi `out_of_stock` lengkap dengan daftar microsite terkait.

### Masih Jadi Masalah & Sumber Kebingungan

1. **Ketidakseimbangan besar antara form Toko vs Microsite** — bahkan berisiko **menghapus data stok dan diskon secara diam-diam** ketika penjual mengedit dari halaman yang berbeda.
2. **Aksi stok terkubur** — di Microsite harus klik *Detail → Edit → Step 2 → scroll*, sedangkan di **Toko tidak ada UI stok sama sekali**.
3. **Stok belum tampil di titik keputusan penting** — kartu grid **Toko**, baris blok **Microsite** (saat tertutup), dan picker **"Pilih dari Toko"** belum menampilkan sisa stok.
4. **Dampak aksi tidak jelas bagi penjual** — penjual tidak diberi tahu secara visual bahwa mengedit produk dari Microsite akan mengubah data global (Toko & microsite lain), sedangkan menghapus microsite ternyata ikut menghapus master produk di backend.

---

## 2. Diagnosis Akar Masalah (Sudut Pandang Sistem Analis)

Meskipun database memakai satu sumber data (`digital_products`), **lapisan form, controller, dan UI berperilaku seolah Toko dan Microsite adalah dua sistem terpisah**:

| Fitur / Field                               | Halaman **Toko** (`_step1-details` & `_step2-pricing`)                                                                           | Editor **Microsite** (`_dp-wizard`)                                                                       | Dampak Tumpang Tindih                                                                                  |
| ------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| **Stok (`has_quantity_limit`, `quantity`)** | **Tidak ada di UI**, tetapi `DigitalProductController::update()` tetap mengirim `has_quantity_limit = false` & `quantity = null` | **Ada** (mode *Tak Terbatas* / *Terbatas*, *Tambah* / *Kurangi* stok)                                     | **Edit produk di Toko diam-diam mematikan batas stok & mengosongkan `quantity`!**                      |
| **Harga Diskon (`sale_price`)**             | Tidak ada input di UI (`index.blade.php` hanya menampilkan jika ada); controller mengirim `null` bila kosong                     | `DigitalProductElementController::store()` baris 92 selalu hardcode `'sale_price' => null`                | **Edit dari Toko maupun Microsite sama-sama menghapus `sale_price`.**                                  |
| **Pay What You Want (PWYW)**                | Ada checkbox `pay_what_want` (field *yatim*, tidak ada di `DigitalProduct::$fillable` & FormRequest)                             | Menggunakan `pricing_type = 'pwyw'`, `price_min`, `price_max`                                             | Pengaturan harga di Toko tidak berefek ke Microsite/checkout.                                          |
| **Jadwal Tayang (`is_scheduled`)**          | Tidak ada                                                                                                                        | Ada (`start_time`, `end_time`)                                                                            | Tidak konsisten saat produk dibuka dari Toko.                                                          |
| **Deliverable (File/Link)**                 | `upload, dropbox, gdrive, other` (`.pdf, .zip, .rar`)                                                                            | `upload, external` (`.jpg, .jpeg, .png, .pdf, .doc, .docx, .zip, .rar`)                                   | Opsi & format file berbeda tergantung dari mana dibuat.                                                |
| **Validasi Stok `0`**                       | `UpdateDigitalProductRequest.php` baris 34 memakai `min:1`                                                                       | `DigitalProductElementController.php` baris 50 memakai `min:0`                                            | Produk habis (`0`) tidak lolos validasi di Toko.                                                       |
| **Toggle Aktif/Nonaktif**                   | Tidak ada di grid/detail                                                                                                         | Ada switch di blok produk, tetapi `ElementVisibilityController` menolak `element_type = 'digitalproduct'` | Switch di Microsite gagal tersimpan (HTTP 422 hanya muncul di console), lalu balik semula saat reload. |

---

## 3. Rekomendasi Arsitektur: Pisahkan Peran "Gudang" vs "Etalase"

Agar penjual tidak pernah bingung soal *"sebaiknya atur di mana?"*, terapkan satu model mental yang tegas:

> **Toko = Gudang / Master Data Produk** (sumber kebenaran tunggal untuk isi produk, harga, diskon, file, dan stok).  
> **Microsite = Etalase / Kurasi Tampilan** (hanya menentukan produk mana yang dipajang, urutannya, dan tampil/sembunyi di halaman tersebut).

```mermaid
flowchart LR
    subgraph Master["Toko (Gudang / Master Data)"]
        P["digital_products\n(judul, media, deskripsi, file,\nharga, diskon, jadwal, stok)"]
        M["Modal Cepat: Atur Stok\n(+ Tambah / - Kurangi / = Opname)"]
        L["product_stock_logs\n(riwayat masuk, keluar, koreksi, terjual)"]
    end

    subgraph Etalase["Microsite (Etalase / Kurasi)"]
        A["Microsite A\n(urutan & visibilitas lokal)"]
        B["Microsite B\n(urutan & visibilitas lokal)"]
    end

    P --> A
    P --> B
    M -->|"POST adjust-stock\n(DB::transaction + lockForUpdate)"| P
    M --> L
    A -.->|"Tombol cepat 'Atur Stok'\nmemanggil modal yg sama"| M
    B -.->|"Tombol cepat 'Atur Stok'\nmemanggil modal yg sama"| M
```

### Pembagian Tanggung Jawab yang Tegas

| Aksi / Atribut                                | Halaman **Toko** (Master)                                                         | Halaman **Microsite** (Etalase)                                                                                                    |
| --------------------------------------------- |:---------------------------------------------------------------------------------:| ---------------------------------------------------------------------------------------------------------------------------------- |
| Judul, deskripsi, foto, file/link deliverable | **Kelola penuh (utama)**                                                          | Tampil ringkasan + tombol **"Edit Info Produk"** (membuka form tunggal yang sama atau diarahkan ke Toko, dengan peringatan global) |
| Harga, diskon, PWYW, jadwal tayang            | **Kelola penuh (utama)**                                                          | Tampil ringkasan status (*Rp 49.000 · Aktif / Terjadwal / Berakhir*)                                                               |
| **Stok produk**                               | **Tampil di kartu & detail + tombol "Atur Stok" + tab Riwayat Stok**              | **Tampil status live di header blok + tombol cepat "Atur Stok"** (memanggil **modal & endpoint yang sama**)                        |
| Urutan produk (drag & drop)                   | Tidak                                                                             | **Ya (lokal per microsite)**                                                                                                       |
| Tampil / sembunyikan di halaman               | Status produk global (*Dijual / Arsip*)                                           | **Ya (toggle lokal per microsite — idealnya via pivot)**                                                                           |
| Menghapus                                     | **Hapus Produk dari Toko** (dengan peringatan: *"Akan dilepas dari X microsite"*) | **Lepas dari Microsite** (*bukan menghapus produk dari Toko*)                                                                      |

### Cara Kerja Alur "Tambah Produk" di Microsite (Anti Tumpang Tindih)

1. Jadikan tab/opsi **"Pilih dari Toko"** sebagai **default** saat penjual menambah blok Produk Digital di Microsite:
   - Tampilkan **pencarian**, **thumbnail**, **harga**, **badge stok live**, dan status **"Sudah dipajang"**.
   - Produk yang stoknya `0` tetap bisa dipilih (misalnya untuk *pre-order* / segera di-restock), tetapi diberi label merah **"Stok Habis"** agar penjual sadar sebelum memajangnya.
2. Pada opsi **"Buat Produk Baru"**, beri keterangan eksplisit di bawah judul opsi:

   > *"Produk baru akan otomatis tersimpan di Toko Anda dan langsung dipasang ke microsite ini."*
3. **Satukan skema form**: kedua pintu (Toko & Microsite) harus memakai **satu sumber validasi dan penyimpanan field** agar tidak ada atribut yang hilang atau ter-reset (`sale_price`, `has_quantity_limit`, `quantity`, `pricing_type`, `is_scheduled`, `deliverable_type`).
4. Pada aksi **Edit** di blok produk Microsite, tampilkan notice singkat:

   > *"Perubahan detail & harga berlaku untuk Toko dan semua microsite yang menampilkan produk ini (saat ini: 2 microsite)."*

---

## 4. Rekomendasi Pengaturan Stok: Tata Cara, Alur, & Peletakan UI/UX

### A. Apakah di manajemen Microsite perlu menampilkan stok saat ini?

**Ya, wajib.** Alasannya sederhana: penjual yang sedang menyusun etalase perlu mengambil keputusan cepat (*"Produk ini masih ada stok tidak? Perlu saya turunkan ke bawah atau restock dulu?"*) tanpa harus membuka halaman Toko di tab lain.

Cukup gunakan **3 level visibilitas stok**:

1. **Selalu terlihat sekilas (1 detik)** — badge status stok langsung di **header blok Microsite**, **kartu produk Toko**, dan **picker Pilih dari Toko**.
2. **Aksi cepat (2–3 klik)** — tombol **"Atur Stok"** yang membuka **modal/drawer ringkas** tanpa perlu masuk wizard edit multi-langkah.
3. **Audit mendalam (opsional, di Toko)** — tab **"Riwayat Stok"** di halaman detail produk Toko untuk melacak kapan stok masuk, dikurangi manual, dikoreksi, atau terjual otomatis.

### B. Tata Cara Penambahan, Pengurangan, & Koreksi Stok

**Prinsip utama: Pisahkan aksi "Edit Info Produk" dari aksi "Atur Stok".**

Mengapa?

- Saat penjual hanya ingin menambah stok 20 pcs setelah restock, mereka **tidak mau** melewati wizard 3 langkah (Detail → Harga → Jadwal).
- Menggabungkan stok ke dalam form edit besar berisiko memicu **lost update** (atau kebingungan *"saya tadi cuma ganti judul, kok stok ikut berubah?"*).

Gunakan **3 mode eksplisit** dalam satu komponen modal/drawer **"Atur Stok"** (berbasis endpoint atomik tunggal `POST /admin/digital-products/{id}/adjust-stock` dengan `DB::transaction` + `lockForUpdate()`):

| Mode                    | Simbol | Kapan Dipakai                                            | Mekanisme Backend                                               | Contoh Hasil                |
| ----------------------- | ------ | -------------------------------------------------------- | --------------------------------------------------------------- | --------------------------- |
| **Tambah Stok**         | `+`    | Restock / kuota baru masuk                               | `quantity = locked_qty + amount`                                | `12 + 10 = 22 pcs`          |
| **Kurangi Stok**        | `-`    | Terjual di luar platform / kuota ditarik / koreksi rusak | `quantity = locked_qty - amount` (gagal `422` bila hasil `< 0`) | `12 - 3 = 9 pcs`            |
| **Atur Ulang (Opname)** | `=`    | Menyamakan angka dengan hitungan nyata (kasus khusus)    | `quantity = new_qty` (wajib konfirmasi / catatan opsional)      | `12 → 50 pcs (selisih +38)` |

> **Catatan tentang mode `=` (Opname):** Meski *delta* (`+ / -`) jauh lebih aman untuk transaksi sehari-hari, beberapa penjual terkadang hanya ingin menyamakan angka fisik (*"saya tidak ingat tadi berapa, pokoknya sisa di tangan saya 15"*). Menaruh **`=` sebagai tab ke-3 dengan label "Stok Opname" + preview selisih (`12 → 15 (+3)`)** tetap aman karena backend mencatat `before_qty`, `after_qty`, dan `delta` di dalam `lockForUpdate()`.

> **Catatan ketika mengubah `Terbatas` ↔ `Tak Terbatas`:**
>
> - Beri konfirmasi ringan saat beralih dari *Terbatas → Tak Terbatas* agar penjual tidak tak sengaja menghilangkan sisa kuota.
> - Simpan angka terakhir (atau minta isi *"Stok Awal"*) saat beralih kembali ke *Terbatas*.

### C. Panduan Peletakan UI & Wireframe

#### 1. Halaman Toko (`/admin/digital-products` — Grid Kartu)

Letakkan **badge stok di sudut kiri atas gambar** (selalu terlihat, tanpa hover) dan **tombol cepat `Atur Stok`** di footer kartu (di atas atau berdampingan dengan aksi Edit):

```text
┌────────────────────────────────┐
│ [● Stok: 12]              [🗑] │  ← Hijau >5 | Kuning 1-5 "Menipis" | Merah 0 "Habis" | Abu ∞
│          Foto Produk           │
│                           [✎]  │
├────────────────────────────────┤
│ Template Notion Planner        │
│ Rp 49.000   Rp 79.000          │
│                                │
│ [🔗 2 microsite]  ★ 4.8 (12)   │  ← Ganti rating statis dgn data asli / penanda microsite
│                                │
│ [ 📦 Atur Stok ]               │  ← Klik langsung buka Modal Atur Stok (tidak pindah halaman)
└────────────────────────────────┘
```

Tambahkan juga **chip filter cepat** di atas grid Toko:
`Semua` · `Stok Menipis (1–5)` · `Stok Habis (0)` · `Tak Terbatas` · `Belum Dipasang`

#### 2. Halaman Detail Produk Toko (`/admin/digital-products/{id}`)

- Ganti badge hardcode `In Stock` menjadi status stok dinamis (`Stok: 12 pcs`, `Menipis: 3 pcs`, `Stok Habis`, atau `∞ Tak Terbatas`).
- Letakkan tombol **[ 📦 Atur Stok ]** berdampingan dengan **[ ✎ Edit Produk ]**.
- Tambahkan blok ringkas **"Dipasang di Microsite"** berisi tautan langsung ke masing-masing editor microsite (membantu penjual melihat keterkaitan Toko ↔ Microsite).
- Tambahkan tab ke-3 **"Riwayat Stok"** (Fase 3) di samping `Deskripsi` dan `Ulasan`.

#### 3. Manajemen Microsite (`/admin/microsites?mode=edit` — Blok Produk)

Tampilkan **badge stok langsung di baris header blok** (saat masih tertutup/collapsed) agar mudah dipindai tanpa klik satu per satu:

```text
┌────────────────────────────────────────────────────────────────────────────┐
│ ⋮⋮ [📦] Template Notion Planner     [● 12 pcs]  [Aktif ●━] [⛓] [Detail ▾] │
└────────────────────────────────────────────────────────────────────────────┘
   └─ Badge stok bisa diklik langsung untuk membuka Modal "Atur Stok"!
   └─ Ikon putus tautan (unlink) menggantikan ikon tempat sampah + tooltip: "Lepas dari Microsite"

Saat dibuka (Expanded):
┌────────────────────────────────────────────────────────────────────────────┐
│ ⓘ Produk berasal dari Toko · Dipasang di 2 microsite (Bio Utama, Promo)   │
│    Perubahan info & stok ikut memperbarui Toko dan microsite lainnya.      │
│                                                                            │
│   Harga          Tipe Kirim       Stok Saat Ini       Status               │
│   Rp 49.000      File Upload      12 pcs              Tayang               │
│                                                                            │
│   [ 📦 Atur Stok ]   [ ✎ Edit di Toko ]   [ ⛓ Lepas dari Microsite ]      │
└────────────────────────────────────────────────────────────────────────────┘
```

#### 4. Picker "Pilih dari Toko" (Saat Tambah Produk ke Microsite)

Tambahkan **stok & penanda jumlah microsite** di bawah harga:

```text
┌────────────────────────────────────────────────────────────────────────────┐
│ 🔍 Cari produk di Toko...                                                  │
├────────────────────────────────────────────────────────────────────────────┤
│ [img]  Template Notion Planner                                  [+ Tambah] │
│        Rp 49.000 · ● Stok: 12 pcs · Dipasang di 1 microsite                │
│                                                                            │
│ [img]  Ebook Copywriting                                        [+ Tambah] │
│        Rp 75.000 · ● Stok Habis (0)                                        │
│                                                                            │
│ [img]  Preset Lightroom                                        [Sudah ada] │
│        Rp 29.000 · ∞ Tak Terbatas                                          │
└────────────────────────────────────────────────────────────────────────────┘
```

> Untuk produk berstatus `Stok Habis (0)`, penjual tetap dapat klik `+ Tambah`, tetapi muncul toast pengingat lembut: *"Produk ditambahkan ke microsite, namun sedang Stok Habis. Klik badge stok untuk restock."*

#### 5. Modal / Drawer Ringkas "Atur Stok" (1 Komponen untuk Toko & Microsite)

Komponen ini mengadopsi desain *stepper + preview + quick pills* yang sudah bagus di `_dp-wizard.blade.php`, tetapi dipindah keluar menjadi **modal mandiri** yang bisa dipanggil dari mana saja (Grid Toko, Detail Toko, Header Blok Microsite, dan tautan dari Notifikasi Stok Habis):

```text
┌──────────────────────────────────────────────┐
│ Atur Stok · Template Notion Planner      [×] │
│ Berlaku di Toko & 2 microsite terkait        │
├──────────────────────────────────────────────┤
│ Pengaturan:  (•) Terbatas   ( ) Tak Terbatas │
├──────────────────────────────────────────────┤
│  Stok Saat Ini          →       Stok Akhir   │
│  ┌────────────┐               ┌────────────┐ │
│  │   12 pcs   │               │   17 pcs   │ │  ← Hijau (+5) / Merah (-5)
│  └────────────┘               └────────────┘ │
│                                              │
│  [ + Tambah ]  [ - Kurangi ]  [ = Opname ]   │  ← Segmented control
│                                              │
│  Jumlah Penambahan                           │
│  [  −  ]          [  5  ]          [  +  ]   │
│  Cepat: [+1] [+5] [+10] [+25] [Reset]        │
│                                              │
│  Catatan (opsional)                          │
│  [ Contoh: Restock batch 2 / terjual di WA ] │
├──────────────────────────────────────────────┤
│  ℹ Stok otomatis berkurang saat transaksi    │
│                        [ Batal ] [ Simpan ]  │
└──────────────────────────────────────────────┘
```

**Detail UX kecil yang sangat membantu:**

- Saat memilih mode **Kurangi**, tombol cepat menampilkan `[-1] [-5] [-10] [Habiskan (12)] [Reset]` dan melarang angka melebihi stok saat ini (inline error merah, tombol *Simpan* nonaktif).
- Saat stok diubah dari `0` menjadi `> 0`, tampilkan toast: *"Stok diperbarui (0 → 10 pcs). Produk kembali dapat dibeli di Toko & semua microsite."*
- Setelah menyimpan dari **Microsite**, perbarui badge stok di blok editor & *phone preview* secara reaktif (tanpa *full page reload*).
- Dari **notifikasi `Stok Produk Habis!`** (`DashboardService.php`), alih-alih hanya membuka halaman editor microsite, tambahkan query param (mis. `?mode=edit&id=X&adjust_stock=PRODUCT_ID`) agar modal **Atur Stok** bisa langsung terbuka otomatis.

### D. Sistem Warna Status Stok & Microcopy

| Status           | Kondisi                      | Warna Badge                           | Label Singkat         | Tooltip / Keterangan                |
| ---------------- | ---------------------------- | ------------------------------------- | --------------------- | ----------------------------------- |
| **Tersedia**     | `> 5`                        | Hijau (`#16a34a` di `#f0fdf4`)        | `Stok: 12` / `12 pcs` | Stok aman, siap dibeli              |
| **Menipis**      | `1–5`                        | Kuning/Amber (`#d97706` di `#fffbeb`) | `Menipis: 3`          | Sisa sedikit, pertimbangkan restock |
| **Habis**        | `0`                          | Merah (`#dc2626` di `#fef2f2`)        | `Habis`               | Tombol beli otomatis dinonaktifkan  |
| **Tak Terbatas** | `has_quantity_limit = false` | Abu (`#475569` di `#f1f5f9`)          | `∞ Tak Terbatas`      | Tidak dibatasi stok                 |

Standar istilah agar tidak membingungkan:

- Di **Microsite**: gunakan **"Lepas dari Microsite"** (ikon *unlink* / `fa-unlink` atau `fa-times-circle`), **bukan** *"Hapus"* dengan ikon tempat sampah.
- Di **Toko**: gunakan **"Hapus Produk"** (ikon tempat sampah), dengan konfirmasi eksplisit jika produk sedang terpasang di ≥ 1 microsite.
- Selalu bedakan **"Ubah Stok"** (*berbasis tambah/kurang*) dengan **"Edit Info Produk"** (*judul, deskripsi, foto, harga, file*).

---

## 5. Temuan Risiko Kode Saat Ini (Terverifikasi dari Repo)

Semua temuan di bawah berasal dari inspeksi langsung kode sumber saat ini (tidak ada kode yang dimodifikasi):

| Prioritas  | Area                             | Lokasi File & Baris                                                                                                                                | Temuan & Risiko                                                                                                                                                                                                                                                                                                                                                        |
| ---------- | -------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Kritis** | Hapus Microsite                  | `app/Http/Controllers/MicrositeController.php` (baris 325–347)                                                                                     | `destroy()` memanggil `$product->delete()` dan **menghapus file `media_files` serta `deliverable_url` dari `Storage::disk('public')`** untuk setiap produk di `blocks_order`. Padahal produk tersebut milik Toko dan bisa terpasang di microsite lain. **Seharusnya hanya menghapus record `Appearance`.**                                                             |
| **Kritis** | Edit Produk dari Toko            | `app/Http/Controllers/AdminSeller/DigitalProductController.php` (baris 194–195) & `_step2-pricing.blade.php`                                       | Form Toko tidak memiliki input `has_quantity_limit` / `quantity`, tetapi controller selalu menulis `$data['has_quantity_limit'] = $request->has('has_quantity_limit')` (`false`) & `quantity = null`. **Mengedit produk dari Toko akan menghapus batas stok & sisa stok yang dibuat di Microsite.**                                                                    |
| **Tinggi** | Reset Diskon                     | `DigitalProductElementController.php` (baris 92) & `DigitalProductController.php` (baris 193)                                                      | Edit dari Microsite selalu mengirim `'sale_price' => null`, sementara form Toko juga tidak memiliki input `sale_price_raw`. Akibatnya diskon produk terhapus diam-diam saat diedit.                                                                                                                                                                                    |
| **Sedang** | Toggle Visibilitas Produk        | `ElementVisibilityController.php` (baris 20) & `element-handlers.js` (baris 1272–1292)                                                             | Validator hanya mengizinkan `in:image,divider,text,video,social`. Toggle pada blok `digitalproduct_{id}` menghasilkan HTTP 422 yang hanya dicatat di console, sedangkan `AppearanceService.php` (baris 78 & 156) memfilter berdasarkan `digital_products.is_active` (global). *(Heuristik: putuskan dulu apakah toggle ini lokal per-microsite atau nonaktif global.)* |
| **Sedang** | Validasi Stok `0`                | `app/Http/Requests/UpdateDigitalProductRequest.php` (baris 34)                                                                                     | Aturan `quantity => 'nullable                                                                                                                                                                                                                                                                                                                                          |
| **Sedang** | Badge Stok Hardcode              | `resources/views/admin_seller/features/digital-products/show.blade.php` (baris 39) & `resources/views/public/product-detail.blade.php` (baris 688) | `<span class="tag-stock">In Stock</span>` masih di-hardcode walaupun bagian bawah `product-detail.blade.php` (baris 728–740) sudah dinamis.                                                                                                                                                                                                                            |
| **Sedang** | Data Picker Kosong Stok          | `MicrositeController.php` (baris 153–177)                                                                                                          | `existingProducts` untuk *"Pilih dari Toko"* belum mengambil `has_quantity_limit`, `quantity`, dan jumlah microsite tempat produk dipasang.                                                                                                                                                                                                                            |
| **Sedang** | Sanitasi DOM Picker              | `public/js/admin/digital-product-wizard.js` (baris 160–163)                                                                                        | *(Heuristik)* Judul produk disisipkan lewat `innerHTML` (`${product.title}`). Saat memperbarui picker untuk badge stok, sebaiknya gunakan `textContent` / escaping agar aman terhadap karakter HTML khusus.                                                                                                                                                            |
| **Rendah** | Field Yatim PWYW & Rating Statis | `_step2-pricing.blade.php` (baris 9–15) & `digital-products/index.blade.php` (baris 430–436)                                                       | Checkbox `pay_what_want` tidak terdaftar di `DigitalProduct::$fillable`, dan bintang rating di kartu Toko masih di-hardcode 4/5 bintang.                                                                                                                                                                                                                               |
| **Rendah** | Belum Ada Endpoint Khusus Stok   | `routes/web/admin_seller.php`                                                                                                                      | Penyesuaian stok saat ini menempel pada `POST /admin/elements/digital-product` (wajib mengirim seluruh field produk), belum tersedia endpoint ringan khusus seperti `POST /admin/digital-products/{id}/adjust-stock`.                                                                                                                                                  |

---

## 6. Roadmap Implementasi Bertahap

### Fase 1 — Amankan Data & Hentikan Reset Diam-diam (*Quick Win*)

1. Perbaiki `MicrositeController::destroy()` agar **tidak** menghapus `DigitalProduct` maupun file storage-nya (cukup `$appearance->delete()`).
2. Di `DigitalProductController::update()`: jangan menimpa `has_quantity_limit`, `quantity`, dan `sale_price` bila field tersebut tidak dikirim dari form Toko (sambil menyatukan form Toko & Microsite).
3. Di `DigitalProductElementController::store()`: hapus hardcode `'sale_price' => null` saat mode edit (`element_id` terisi).
4. Samakan validasi `quantity` (`min:0`) di `UpdateDigitalProductRequest.php` dan selaraskan pilihan/ekstensi `deliverable_type`.
5. Ganti badge `<span class="tag-stock">In Stock</span>` yang di-hardcode di detail admin & publik agar mengikuti status stok asli.
6. Perbaiki microcopy & ikon tombol di blok Microsite: **"Lepas dari Microsite"** (`fa-unlink`) + tambahkan keterangan global pada modal/wizard edit.

### Fase 2 — Satu Modal "Atur Stok" & Visibilitas Merata

1. Tambahkan endpoint atomik ringan `POST /admin/digital-products/{id}/adjust-stock` (`DB::transaction` + `lockForUpdate()`) yang mendukung mode `add`, `subtract`, `set` (opname), dan toggle `has_quantity_limit` dengan validasi lengkap.
2. Buat **satu komponen Blade + JS Modal "Atur Stok"** (reusable di Grid Toko, Detail Toko, Header Blok Microsite, dan deep-link notifikasi `oos_{id}`).
3. Tampilkan **badge status stok live** + badge **`N microsite`** di:
   - Grid produk **Toko** (`digital-products/index.blade.php`) + filter cepat (*Menipis*, *Habis*, *Tak Terbatas*).
   - **Header blok** produk Microsite (saat *collapsed*, tanpa perlu klik *Detail*).
   - Picker **"Pilih dari Toko"** (`MicrositeController::index()` + `renderTokoProductList()`).
4. Gunakan `textContent` saat merender teks judul produk di picker Microsite.
5. Satukan field **Toko** dan **Microsite** (termasuk `pricing_type` PWYW, `sale_price`, `is_scheduled`, serta `quantity_min`).

### Fase 3 — Riwayat Stok & Skala Multi-Microsite

1. Buat tabel **`product_stock_logs`**:
   - Kolom: `id`, `product_id`, `actor_id` (nullable untuk transaksi pembeli), `type` (`increment` | `decrement` | `set` | `sale`), `delta`, `before_qty`, `after_qty`, `reason`, `reference_id` (mis. `order_id`), `created_at`.
   - Catat log dari endpoint `adjust-stock`, `DigitalProductService`, dan `CheckoutService`, lalu tampilkan tab **"Riwayat Stok"** di detail produk Toko.
2. Ganti penyimpanan produk di `appearances.blocks_order` menjadi tabel pivot **`appearance_product`** (`appearance_id`, `digital_product_id`, `is_visible`, `sort_order`), sehingga:
   - Toggle **Aktif / Nonaktif** di Microsite A benar-benar bersifat **lokal** dan tidak memengaruhi Microsite B maupun Toko.
   - Query *"Dipasang di N microsite"* menjadi cepat, akurat, dan mudah difilter dengan relasi Eloquent standar.
