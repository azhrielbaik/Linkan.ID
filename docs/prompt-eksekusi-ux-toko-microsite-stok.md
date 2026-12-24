# Prompt Eksekusi: Perbaikan Arsitektur & UI/UX Toko, Microsite, dan Pengaturan Stok (Linkan.ID)

> **Sumber analisis:** [analisis-ux-toko-microsite-stok.md](file:///home/rakanyuka/Documents/PKL%20-%20IndoBuzz/project/Linkan.ID/docs/analisis-ux-toko-microsite-stok.md)  
> **Tujuan dokumen:** Menyediakan **master prompt** dan **prompt modular per fase** yang siap langsung disalin ke AI coding assistant (Cursor, Claude Code, Antigravity, Copilot, dll.) untuk mengeksekusi seluruh rekomendasi secara aman, bertahap, terverifikasi, dan tanpa regresi (*zero regression*).  
> **Teknik prompt engineering yang diterapkan:** Role-Based System Prompting, Ground-Truth Context Injection, Chain-of-Thought + Self-Verification Gates, Progressive Phase Disclosure, Structured Output Contract, Few-Shot Specs, dan Error Recovery & Decision Gates.

---

## Panduan Penggunaan

1. **Disarankan menjalankan per fase** (Fase 1 → verifikasi → Fase 2 → verifikasi → Fase 3) agar diff mudah direview dan risiko regresi minimal.
2. Sebelum menjalankan prompt, tentukan nilai variabel pada **Parameter Konfigurasi Eksekusi** di bawah ini (atau biarkan default):
   - `TARGET_PHASE`: `FASE_1` | `FASE_2` | `FASE_3` | `SEMUA` *(default: `FASE_1`)*
   - `VISIBILITY_TOGGLE_SCOPE`: `LOCAL_PER_MICROSITE` | `GLOBAL_IS_ACTIVE` | `TUNDA_KE_FASE_3` *(default: `TUNDA_KE_FASE_3` — tanyakan atau biarkan sampai pivot Fase 3)*
   - `RUN_MIGRATIONS`: `YA` | `HANYA_BUAT_FILE` *(default: `YA` pada environment lokal/test)*
   - `PRESERVE_EXISTING_I18N`: `YA` *(ikuti helper `__()` bila teks sudah dilokalkan)*
3. Untuk eksekusi cepat, salin salah satu blok prompt siap pakai di bagian:
   - [A. Master Prompt (Semua Fase / Berparameter)](#a-master-prompt-siap-pakai-berparameter)
   - [B. Prompt Eksekusi Fase 1 — Amankan Data & Hentikan Reset Diam-diam](#b-prompt-eksekusi-fase-1--amankan-data--hentikan-reset-diam-diam)
   - [C. Prompt Eksekusi Fase 2 — Modal Atur Stok, Endpoint Atomik & Visibilitas Live](#c-prompt-eksekusi-fase-2--modal-atur-stok-endpoint-atomik--visibilitas-live)
   - [D. Prompt Eksekusi Fase 3 — Riwayat Stok & Pivot Multi-Microsite](#d-prompt-eksekusi-fase-3--riwayat-stok--pivot-multi-microsite)
   - [E. Prompt Audit & Verifikasi Pasca-Eksekusi](#e-prompt-audit--verifikasi-pasca-eksekusi)

---

## Catatan Ground-Truth (Verifikasi Kode Aktual vs Dokumen Analisis)

> [!IMPORTANT]
> Saat prompt ini disusun, file-file utama di repositori telah diverifikasi langsung. Perbedaan kecil di bawah ini **sudah dikoreksi** agar AI eksekutor tidak salah path atau memperbaiki bagian yang sebenarnya sudah dinamis:

1. **Path `DigitalProductElementController.php`:** berada di `app/Http/Controllers/AdminSeller/Microsite/DigitalProductElementController.php` (bukan di root `Controllers`).
2. **Aturan validasi `quantity`:**
   - `app/Http/Requests/UpdateDigitalProductRequest.php` (baris 34): `'quantity' => 'nullable|integer|min:1',` → wajib diubah menjadi `min:0`.
   - `app/Http/Requests/StoreDigitalProductRequest.php` (baris 34): `'quantity' => 'nullable|integer|required_if:has_quantity_limit,1',` → tambahkan `min:0` agar konsisten saat stok awal dibuat `0`.
3. **Status rating bintang (perbedaan aktual):**
   - `resources/views/admin_seller/features/digital-products/index.blade.php` (baris 430–448) **sudah dinamis** menggunakan `$reviewsCount` & `$avgRating` (jangan ditimpa ulang).
   - `resources/views/admin_seller/features/digital-products/show.blade.php` **sudah dinamis** untuk rating, tetapi badge `<span class="tag-stock">In Stock</span>` (baris 39) **masih hardcode**.
   - `resources/views/public/product-detail.blade.php` **masih hardcode** untuk `<span class="tag-stock">In Stock</span>` (baris 688) **dan** rating bintang statis `(236 reviews)` (baris 706–713).
4. **Status hapus produk dari Microsite:**
   - `MicrositeElementManager::destroyDigitalProduct()` (baris 313–329) **sudah aman** (hanya memanggil `$appearance->removeBlock('digitalproduct_'.$product->id)`).
   - `MicrositeController::destroy()` (baris 325–347) **masih KRITIS** — menghapus record `DigitalProduct` serta file `media_files` dan `deliverable_url` dari `Storage::disk('public')` ketika microsite dihapus!
5. **Test suite yang tersedia & relevan:**
   - `tests/Feature/MicrositeProductStockTest.php`
   - `tests/Feature/DigitalProductStoreTest.php`
   - `tests/Feature/DigitalProductTest.php`
   - `tests/Feature/MicrositeEditTest.php`
   - `tests/Feature/ElementVisibilityTest.php`
   - `tests/Feature/AppearanceTest.php`
   - `tests/Unit/MicrositeElementManagerTest.php`
   - `tests/Unit/AppearanceTest.php`

---

## A. Master Prompt Siap Pakai (Berparameter)

Salin seluruh blok markdown di bawah ini ke AI coding assistant Anda.

````markdown
# ROLE & CONTEXT
Anda adalah Senior Full-Stack Laravel 11 & UX Engineer yang bertugas mengeksekusi perbaikan arsitektur, keamanan data, dan UI/UX pada repositori **Linkan.ID** (Laravel 11, PHP 8.2, Blade, Vanilla JS) berdasarkan dokumen analisis `docs/analisis-ux-toko-microsite-stok.md`.

# PARAMETER EKSEKUSI
- TARGET_PHASE: {{TARGET_PHASE}}               # FASE_1 | FASE_2 | FASE_3 | SEMUA
- VISIBILITY_TOGGLE_SCOPE: {{VISIBILITY_TOGGLE_SCOPE}} # LOCAL_PER_MICROSITE | GLOBAL_IS_ACTIVE | TUNDA_KE_FASE_3
- RUN_MIGRATIONS: {{RUN_MIGRATIONS}}           # YA | HANYA_BUAT_FILE
- PRESERVE_EXISTING_I18N: {{PRESERVE_EXISTING_I18N}}   # YA | TIDAK

# MODEL MENTAL ARSITEKTUR (WAJIB DIPERTAHANKAN)
1. **Toko (`/admin/digital-products`) = Gudang / Master Data Produk**
   - Sumber kebenaran tunggal (`digital_products`) untuk judul, deskripsi, foto, file/link deliverable, harga, diskon (`sale_price`), PWYW (`pricing_type`, `price_min`, `price_max`), jadwal (`is_scheduled`, `start_time`, `end_time`), dan stok.
2. **Microsite (`/admin/microsites`) = Etalase / Kurasi Tampilan**
   - Hanya mengatur produk mana yang dipajang, urutannya, dan tampil/sembunyi lokal.
   - Menghapus microsite atau melepas produk dari microsite **TIDAK BOLEH** menghapus record master `digital_products` maupun file di `Storage::disk('public')`.
3. **Pengaturan Stok = Aksi Mandiri & Atomik**
   - Dipisahkan dari form Edit Info Produk.
   - Semua perubahan stok wajib berjalan di dalam `DB::transaction()` dengan `lockForUpdate()`, menolak stok negatif (`422`), dan menghapus `notification_reads` dengan `notification_key = "oos_{$product->id}"` ketika stok berubah dari `0` menjadi `> 0`.

# NON-NEGOTIABLE CONSTRAINTS (GUARDRAILS)
1. **Inspeksi Sebelum Mengedit:** Baca setiap file target terlebih dahulu sebelum mengubahnya. Jangan mengasumsikan isi baris tanpa membaca file aktual.
2. **Zero Silent Data Loss:** Operasi edit di Toko maupun Microsite dilarang menimpa field yang tidak dikirim form (`has_quantity_limit`, `quantity`, `sale_price`, `pricing_type`, `price_min`, `price_max`, `is_scheduled`, `start_time`, `end_time`, `deliverable_type`).
3. **Keamanan & Otorisasi:**
   - Semua endpoint baru wajib berada dalam grup middleware `auth` di `routes/web/admin_seller.php` dan memverifikasi kepemilikan `user_id === Auth::id()` (atau `getProduct($id, Auth::id())`).
   - Dilarang menyisipkan judul/nama produk user via `innerHTML` di JS — wajib gunakan `textContent` atau fungsi escape HTML.
   - Dilarang memperkenalkan mass assignment baru tanpa validasi FormRequest / `$request->validate()`.
4. **Cakupan Minimal & Bersih:** Jangan melakukan refactoring di luar ruang lingkup fase aktif (mis. jangan memodifikasi modul payouts, shortlinks, atau platform admin). Jangan menimpa logika rating dinamis yang sudah ada di `digital-products/index.blade.php` atau `digital-products/show.blade.php`.
5. **Decision Gate (Tanya / Tahan Jika Ambigu):**
   - Jika `VISIBILITY_TOGGLE_SCOPE == TUNDA_KE_FASE_3`, **jangan** mengubah `ElementVisibilityController.php` menjadi toggle global diam-diam — cukup beri catatan risiko atau nonaktifkan secara eksplisit di UI jika belum didukung.
   - Jika menemukan konflik skema database atau test lama yang mengasumsikan perilaku bug lama (mis. test mengharapkan `MicrositeController::destroy` menghapus produk), **henti sejenak**, jelaskan temuan, lalu perbarui test hanya jika perubahan perilaku memang diminta oleh dokumen analisis.

# PROTOKOL KERJA (CHAIN-OF-THOUGHT & SELF-VERIFICATION)
Lakukan 4 langkah ini secara berurutan untuk setiap fase yang dieksekusi:
1. **Rencana Singkat:** Daftar file yang akan dibaca/diubah beserta risiko regresi yang mungkin muncul.
2. **Implementasi Bertahap:** Terapkan perubahan sekecil dan sebersih mungkin mengikuti konvensi Laravel & Blade di repositori ini.
3. **Pengujian & Verifikasi:**
   - Tambahkan/perbarui Feature & Unit test untuk setiap perbaikan kritis.
   - Jalankan test relevan (`php artisan test --filter=...`) dan **seluruh test suite** (`php artisan test`).
   - Pastikan style sesuai (jika ada Pint: `./vendor/bin/pint --test` pada file yang diubah).
4. **Laporan Terstruktur:** Keluarkan laporan akhir sesuai template di bagian `# FORMAT LAPORAN WAJIB` di bawah ini sebelum lanjut ke fase berikutnya.

# DETAIL TUGAS PER FASE

## FASE 1 — Amankan Data & Hentikan Reset Diam-diam (Quick Win)
1. **Perbaiki `app/Http/Controllers/MicrositeController.php` (`destroy`, sekitar baris 325–347):**
   - Hapus loop yang memanggil `Storage::disk('public')->delete(...)` dan `$product->delete()` untuk produk di `blocks_order`.
   - `destroy()` cukup menghapus record `$appearance->delete()` (dan tetap redirect dengan pesan sukses).
   - Pastikan produk master di `digital_products` beserta file `media_files` / `deliverable_url` tetap utuh dan tetap muncul di Toko maupun microsite lain.
2. **Perbaiki `app/Http/Controllers/AdminSeller/DigitalProductController.php` (`update`, sekitar baris 185–208):**
   - Gunakan `exists()` / `has()` yang eksplisit — JANGAN menimpa `sale_price`, `has_quantity_limit`, atau `quantity` jika input tersebut tidak ada di request/form Toko!
   - Gunakan pola aman berikut:
     ```php
     if ($request->has('sale_price_raw')) {
         $data['sale_price'] = $request->filled('sale_price_raw') ? $request->sale_price_raw : null;
     }
     if ($request->has('has_quantity_limit')) {
         $hasLimit = $request->boolean('has_quantity_limit');
         $data['has_quantity_limit'] = $hasLimit;
         if (! $hasLimit) {
             $data['quantity'] = null;
         } elseif ($request->filled('quantity')) {
             $data['quantity'] = (int) $request->input('quantity');
         }
     }
     ```
   - Cek juga `DigitalProductService::updateProduct()` (baris 91–103 & 199–206) agar aman jika `$data['platform_type']` tidak berubah/tidak dikirim, serta agar tidak menghapus `quantity` lama secara tidak sengaja ketika `has_quantity_limit` bernilai `true` dan `stockAdjustment === null`.
3. **Perbaiki `app/Http/Controllers/AdminSeller/Microsite/DigitalProductElementController.php` (`store`, sekitar baris 92):**
   - Hapus hardcode `'sale_price' => null` saat mode edit (`$request->filled('element_id')`).
   - Saat mode edit, hanya sertakan `sale_price` jika request benar-benar mengirim field tersebut (`$request->has('sale_price') || $request->has('sale_price_raw')`).
   - Pada mode create baru, default `null` diperbolehkan bila memang tidak dikirim.
4. **Samakan validasi stok `0` & ekstensi deliverable:**
   - `app/Http/Requests/UpdateDigitalProductRequest.php`: ubah `'quantity' => 'nullable|integer|min:1'` → `'nullable|integer|min:0'`.
   - `app/Http/Requests/StoreDigitalProductRequest.php`: ubah `'quantity' => 'nullable|integer|required_if:has_quantity_limit,1'` → `'nullable|integer|min:0|required_if:has_quantity_limit,1'`.
   - Periksa & selaraskan ekstensi `platform_file` / `deliverable_file` antara Toko (`StoreDigitalProductRequest`, `UpdateDigitalProductRequest`) dan Microsite (`DigitalProductElementController::uploadDeliverable`): pastikan format yang didukung konsisten (`pdf,doc,docx,jpg,jpeg,png,zip,rar`) dan jangan merusak validasi existing.
5. **Ganti badge stok hardcode `In Stock`:**
   - `resources/views/admin_seller/features/digital-products/show.blade.php` (baris 39): ganti `<span class="tag-stock">In Stock</span>` menjadi badge dinamis berdasarkan `$product->hasStockLimit()`, `$product->quantity`, dan `$product->isOutOfStock()` (`Stok: N pcs`, `Menipis: N pcs`, `Stok Habis`, atau `∞ Tak Terbatas`) dengan skema warna:
     - Tersedia (`> 5`): `#16a34a` di `#f0fdf4`
     - Menipis (`1–5`): `#d97706` di `#fffbeb`
     - Habis (`0`): `#dc2626` di `#fef2f2`
     - Tak Terbatas: `#475569` di `#f1f5f9`
   - `resources/views/public/product-detail.blade.php` (baris 688): ganti `<span class="tag-stock">In Stock</span>` menjadi badge dinamis yang sama (dan gunakan terjemahan `__('microsite.out_of_stock')` / `__('microsite.unlimited')` jika tersedia). Cek baris 706–713 (`(236 reviews)` hardcode) dan gunakan data review asli bila variabelnya tersedia di view; jika tidak tersedia, laporkan saja atau ambil dari controller dengan query aman.
6. **Perbaiki microcopy & peringatan dampak global di editor Microsite:**
   - Pada blok produk di editor microsite (cek partial terkait di `resources/views/admin_seller/features/microsites/` dan `public/js/admin/`): ganti label/tooltip/ikon tombol hapus menjadi **"Lepas dari Microsite"** dengan ikon unlink (`fa-unlink` / `fa-link-slash`).
   - Pada modal/wizard edit produk di `_dp-wizard.blade.php`: tampilkan notice info singkat: *"Perubahan detail & harga berlaku untuk Toko dan semua microsite yang menampilkan produk ini."* (sertakan jumlah microsite aktual bila data tersedia).
   - Pada opsi **"Buat Produk Baru"** di wizard Microsite, tambahkan keterangan: *"Produk baru akan otomatis tersimpan di Toko Anda dan langsung dipasang ke microsite ini."*
7. **Tambahkan / perbarui automated test Fase 1:**
   - Menghapus microsite tidak menghapus `DigitalProduct` maupun file storage terkait.
   - Edit produk via Toko tanpa field stok/diskon tidak menghapus `has_quantity_limit`, `quantity`, maupun `sale_price`.
   - Edit produk via Microsite tidak menghapus `sale_price` yang sudah ada.
   - Produk dengan `quantity = 0` lolos validasi `UpdateDigitalProductRequest` dan `StoreDigitalProductRequest`.
   - Badge stok dinamis tampil akurat di detail admin dan publik.

## FASE 2 — Satu Modal "Atur Stok", Endpoint Atomik Ringan & Visibilitas Live
1. **Endpoint atomik ringan `POST /admin/digital-products/{id}/adjust-stock`:**
   - Daftarkan route di `routes/web/admin_seller.php` di dalam grup `admin.` + middleware `auth`:
     ```php
     Route::post('/digital-products/{id}/adjust-stock', [AdminDigitalProductController::class, 'adjustStock'])
         ->name('digital-products.adjust-stock');
     ```
   - Buat FormRequest `app/Http/Requests/AdjustDigitalProductStockRequest.php` dengan aturan:
     - `has_quantity_limit`: `nullable|boolean` (wajib bila toggle mode `Terbatas` ↔ `Tak Terbatas`)
     - `mode`: `required_if:has_quantity_limit,1|nullable|in:add,subtract,set`
     - `amount`: `required_with:mode|nullable|integer|min:0|max:10000000`
     - `reason`: `nullable|string|max:255`
   - Tambahkan method atomik di `DigitalProductService::adjustStockStandalone(int $productId, int $userId, array $payload): array`:
     - Jalankan dalam `DB::transaction()` + `DigitalProduct::where('id', $productId)->where('user_id', $userId)->lockForUpdate()->firstOrFail()`.
     - Dukung 3 mode eksplisit (`add`, `subtract`, `set`/opname) serta transisi `Terbatas` ↔ `Tak Terbatas`.
     - Validasi bisnis:
       - `subtract` melebihi stok saat ini → lempar `ValidationException` (HTTP 422).
       - `add` menghasilkan `> 10000000` → lempar `ValidationException` (HTTP 422).
       - Jika beralih dari `0` → `> 0` → hapus `notification_reads` untuk `notification_key = 'oos_'.$product->id`.
     - Kembalikan JSON terstruktur:
       ```json
       {
         "success": true,
         "product_id": 12,
         "has_quantity_limit": true,
         "stock_before": 12,
         "stock_after": 17,
         "delta": 5,
         "mode": "add",
         "status": "in_stock",
         "label": "Stok: 17 pcs",
         "restocked_from_zero": false,
         "message": "Stok berhasil diperbarui (12 → 17 pcs)."
       }
       ```
       Nilai `status`: `unlimited` | `in_stock` (`> 5`) | `low_stock` (`1–5`) | `out_of_stock` (`0`).
   - Pastikan method lama `applyStockAdjustment()` di `DigitalProductService` tidak menduplikasi logika (gunakan helper tunggal yang dipakai bersama).
2. **Satu Komponen Reusable Modal "Atur Stok":**
   - Buat Blade partial `resources/views/admin_seller/partials/_stock-adjust-modal.blade.php` + JS `public/js/admin/stock-adjust-modal.js`.
   - Fitur UX wajib:
     - Header menampilkan nama produk + keterangan `"Berlaku di Toko & {N} microsite terkait"`.
     - Toggle **Terbatas** / **Tak Terbatas** (konfirmasi ringan saat beralih *Terbatas → Tak Terbatas* agar tidak menghapus kuota tak sengaja; minta *Stok Awal* bila beralih kembali ke *Terbatas*).
     - Preview langsung **Stok Saat Ini → Stok Akhir** beserta selisih warna (hijau `+X` / merah `-X`).
     - Segmented control 3 mode: **`+ Tambah`**, **`- Kurangi`**, **`= Opname`**.
     - Stepper `- / +`, input angka-saja, dan quick pills kontekstual:
       - Mode Tambah: `[+1] [+5] [+10] [+25] [Reset]`
       - Mode Kurangi: `[-1] [-5] [-10] [Habiskan (N)] [Reset]` (blokir angka > stok saat ini dengan inline error merah & disable tombol Simpan)
       - Mode Opname: preview selisih `(before → after, ±delta)`
     - Input catatan opsional (`reason`).
     - Submit via `fetch` ke `POST /admin/digital-products/{id}/adjust-stock` dengan CSRF token, loading state, penanganan error 422 inline, dan toast sukses.
     - Dispatch CustomEvent `window.dispatchEvent(new CustomEvent('stock:updated', { detail: payload }))` agar semua badge stok di Grid Toko, Detail Toko, Header Blok Microsite, dan phone preview terupdate reaktif tanpa reload.
3. **Suntikkan Badge Stok Live & Jumlah Microsite di 3 Titik Keputusan:**
   - **Grid Produk Toko** (`AdminSeller\DigitalProductController::index()` + `digital-products/index.blade.php`):
     - Hitung jumlah microsite per produk (efisien: 1 query `Appearance::where('user_id', ...)->get(['id', 'blocks_order'])`, hindari N+1).
     - Tampilkan badge stok di sudut kiri atas gambar (selalu terlihat tanpa hover), badge `N microsite`, dan tombol cepat **`Atur Stok`** di footer kartu yang memanggil modal.
     - Tambahkan chip filter cepat: `Semua`, `Stok Menipis (1–5)`, `Stok Habis (0)`, `Tak Terbatas`, `Belum Dipasang`.
   - **Detail Produk Toko** (`digital-products/show.blade.php`):
     - Letakkan tombol **`Atur Stok`** di samping **`Edit Produk`**.
     - Tambahkan blok ringkas **"Dipasang di Microsite"** dengan link ke editor masing-masing microsite.
   - **Editor Microsite & Picker "Pilih dari Toko"**:
     - Tampilkan badge stok live langsung di **header blok** produk (saat collapsed); klik badge langsung membuka Modal **"Atur Stok"**.
     - Di `MicrositeController::index()` (baris 153–177), perluas `$existingProducts` dengan `has_quantity_limit`, `quantity`, dan `microsite_count`.
     - Di `public/js/admin/digital-product-wizard.js` (`renderTokoProductList`, baris 135–190):
       - **Wajib ganti `innerHTML` untuk `${product.title}` dan `${product.price}` dengan DOM API `textContent`** agar aman dari HTML/XSS injection.
       - Tampilkan badge stok live dan teks `Dipasang di N microsite`.
       - Produk stok `0` tetap bisa ditambahkan dengan label merah `Stok Habis (0)` + toast pengingat lembut setelah ditambahkan.
       - Jadikan tab **"Pilih dari Toko"** sebagai default saat membuka tambah Produk Digital.
4. **Deep-Link dari Notifikasi Stok Habis (`DashboardService.php`, baris 375–380):**
   - Tambahkan query parameter `adjust_stock => $product->id` pada `$targetUrl` notifikasi `out_of_stock`.
   - Saat halaman editor Microsite atau index Toko memuat query param `adjust_stock`, buka otomatis Modal **"Atur Stok"** untuk produk tersebut (hanya jika produk milik user & ditemukan).
5. **Penyatuan Field Form Toko (PWYW, Diskon, Jadwal):**
   - Tambahkan dukungan input `sale_price_raw`, `has_quantity_limit` / preview stok (mengarahkan perubahan angka ke Modal Atur Stok atau mode atomik), `pricing_type` (fixed / pwyw menggantikan field yatim `pay_what_want`), dan `is_scheduled` (`start_time`, `end_time`) agar tidak ada lagi ketimpangan Toko vs Microsite.
   - Jika `VISIBILITY_TOGGLE_SCOPE == GLOBAL_IS_ACTIVE`, sesuaikan `ElementVisibilityController`; jika `TUNDA_KE_FASE_3`, jangan ubah perilakunya diam-diam dan catat di laporan.
6. **Automated Test Fase 2:**
   - Endpoint `adjust-stock`: mode `add`, `subtract`, `set`, overflow/underflow 422, toggle `Terbatas` ↔ `Tak Terbatas`, unauthorized user (404/403), reset `oos_{id}` saat restock dari `0` → `> 0`.
   - `MicrositeController::index()` menyertakan `has_quantity_limit`, `quantity`, dan `microsite_count` di `$existingProducts`.
   - Deep-link notifikasi `out_of_stock` menghasilkan URL dengan parameter `adjust_stock`.

## FASE 3 — Riwayat Stok (`product_stock_logs`) & Skala Multi-Microsite (`appearance_product`)
1. **Tabel & Model `product_stock_logs`:**
   - Buat migration dengan kolom: `id`, `product_id` (FK cascade/nullOnDelete ke `digital_products`), `actor_id` (nullable FK ke `users`), `type` (`increment`, `decrement`, `set`, `sale`), `delta` (signed int), `before_qty` (nullable int), `after_qty` (nullable int), `reason` (nullable string 255), `reference_id` (nullable string/int untuk `order_id`/transaction), `created_at` (indexed pada `(product_id, created_at)`).
   - Catat log dari:
     - `DigitalProductService::adjustStockStandalone()` & `applyStockAdjustment()`
     - `CheckoutService` saat transaksi sukses mengurangi stok (`type = 'sale'`, `actor_id = null`, `reference_id = order/transaction id`).
   - Tambahkan relasi `stockLogs()` pada model `DigitalProduct`.
   - Tambahkan tab ke-3 **"Riwayat Stok"** di `resources/views/admin_seller/features/digital-products/show.blade.php` (tampilan tabel/timeline dengan filter ringan, badge warna `+ / - / = / terjual`, aktor, catatan, dan pagination).
2. **Pivot `appearance_product` untuk Visibilitas Lokal Multi-Microsite:**
   - Buat migration tabel pivot `appearance_product`: `id`, `appearance_id` (FK cascade), `digital_product_id` (FK cascade), `is_visible` (boolean default `true`), `sort_order` (integer default `0`), timestamps, dan unique index `(appearance_id, digital_product_id)`.
   - Sertakan script/backfill data aman di migration (membaca `appearances.blocks_order` existing untuk setiap item `digitalproduct_{id}`) agar zero data loss.
   - Tambahkan relasi Eloquent `digitalProducts()` pada `Appearance` dan `appearances()` pada `DigitalProduct`.
   - Pertahankan **backward compatibility sementara** dengan `blocks_order` bila bagian drag-and-drop frontend masih membutuhkannya, lalu sinkronkan `appearance_product` pada operasi `pinExisting`, `destroyDigitalProduct`, `reorder`, dan `toggleVisibility`.
   - Aktifkan dukungan `digitalproduct` di `ElementVisibilityController.php` agar toggle Aktif/Nonaktif di Microsite A bersifat **lokal** (memperbarui `appearance_product.is_visible` tanpa memengaruhi Microsite B maupun `digital_products.is_active` global).
   - Perbarui query `AppearanceService.php` untuk menghormati `appearance_product.is_visible` saat merender microsite publik.
   - Perbarui query jumlah microsite & filter `Belum Dipasang` di Toko agar memakai `withCount('appearances')` / `doesntHave('appearances')`.
3. **Automated Test Fase 3:**
   - Pencatatan `product_stock_logs` akurat untuk `increment`, `decrement`, `set`, dan `sale` dari checkout.
   - Toggle visibilitas `digitalproduct` di Microsite A menyembunyikan produk hanya di Microsite A, tidak di Microsite B dan tidak mengubah `digital_products.is_active`.
   - Migration backfill memindahkan seluruh referensi `digitalproduct_{id}` dari `blocks_order` ke `appearance_product` tanpa duplikasi.

# FORMAT LAPORAN WAJIB (OUTPUT CONTRACT)
Setiap selesai satu fase, berikan laporan persis dengan struktur ini:

```markdown
## Laporan Eksekusi — [FASE X]

### 1. Ringkasan Perubahan
| File | Aksi (Edit/Baru) | Tujuan & Dampak |
|---|---|---|
| ... | ... | ... |

### 2. Verifikasi Guardrail Keamanan Data
- [ ] Tidak ada silent overwrite field (`sale_price`, `has_quantity_limit`, `quantity`, dll.)
- [ ] Hapus microsite / lepas produk tidak menghapus master `digital_products` atau file storage
- [ ] Semua query & endpoint memeriksa kepemilikan `user_id`
- [ ] Tidak ada `innerHTML` tidak aman untuk teks input user (jika menyentuh JS)
- [ ] Perubahan stok berjalan atomik (`DB::transaction` + `lockForUpdate`)

### 3. Hasil Pengujian
- Perintah dijalankan: `...`
- Status: PASS / FAIL (`X passed, Y assertions, Z failed`)
- Test baru/diperbarui: ...
- Pint / lint check: ...

### 4. Deviasi / Keputusan yang Ditunda / QA Manual
- ...

### 5. Kesiapan Fase Berikutnya
- SIAP / BELUM SIAP (alasan singkat)
```
````

---

## B. Prompt Eksekusi Fase 1 — Amankan Data & Hentikan Reset Diam-diam

Cocok untuk *quick win* pertama yang bisa langsung digabungkan ke branch/PR terpisah.

````markdown
Anda adalah Senior Laravel 11 Engineer. Eksekusi **hanya FASE 1** pada repositori Linkan.ID sesuai `docs/analisis-ux-toko-microsite-stok.md`.

### Langkah Wajib
1. **Baca dulu file target sebelum mengedit:**
   - `app/Http/Controllers/MicrositeController.php` (method `destroy`, baris 325–347)
   - `app/Http/Controllers/AdminSeller/DigitalProductController.php` (method `update`, baris 185–208)
   - `app/Http/Controllers/AdminSeller/Microsite/DigitalProductElementController.php` (method `store`, baris 45–115)
   - `app/Services/AdminSeller/DigitalProductService.php` (method `updateProduct` & `applyStockAdjustment`)
   - `app/Http/Requests/UpdateDigitalProductRequest.php` & `StoreDigitalProductRequest.php`
   - `resources/views/admin_seller/features/digital-products/show.blade.php` (baris 35–45)
   - `resources/views/public/product-detail.blade.php` (baris 685–745)
   - View & JS blok produk Microsite yang memuat tombol hapus/edit produk & wizard (`resources/views/admin_seller/features/microsites/partials/_dp-wizard.blade.php`)

2. **Perubahan yang harus diterapkan:**
   - `MicrositeController::destroy()`: hapus logika yang menghapus `DigitalProduct` dan file `media_files` / `deliverable_url` dari storage. Cukup `$appearance->delete()`.
   - `DigitalProductController::update()`: jangan menimpa `sale_price`, `has_quantity_limit`, atau `quantity` bila field tidak ada di request. Pastikan `DigitalProductService::updateProduct()` tetap mempertahankan nilai lama jika key tidak dikirim.
   - `DigitalProductElementController::store()`: hapus hardcode `'sale_price' => null` saat mode edit (`element_id` terisi).
   - `UpdateDigitalProductRequest.php` & `StoreDigitalProductRequest.php`: ubah/tambahkan validasi `quantity` menjadi `min:0`, dan selaraskan ekstensi file deliverable (`pdf,doc,docx,jpg,jpeg,png,zip,rar`) dengan endpoint Microsite.
   - Ganti `<span class="tag-stock">In Stock</span>` yang hardcode di `show.blade.php` (admin) dan `product-detail.blade.php` (publik) menjadi badge dinamis sesuai status stok asli (Tersedia >5 hijau, Menipis 1–5 kuning, Habis 0 merah, ∞ Tak Terbatas abu).
   - Perbarui label/ikon tombol di blok Microsite menjadi **"Lepas dari Microsite"** (`fa-unlink`) dan tambahkan notice bahwa perubahan info/harga berlaku untuk Toko dan seluruh microsite terkait. Tambahkan pula keterangan di opsi "Buat Produk Baru" bahwa produk otomatis tersimpan di Toko.
   - **Jangan** ubah rating bintang yang sudah dinamis di `digital-products/index.blade.php` dan `digital-products/show.blade.php`.

3. **Verifikasi & Test:**
   - Tambahkan Feature test di `tests/Feature/` untuk membuktikan:
     1. Hapus microsite tidak menghapus `DigitalProduct` maupun file storage.
     2. Edit dari Toko tanpa field stok/diskon mempertahankan `has_quantity_limit`, `quantity`, dan `sale_price`.
     3. Edit dari Microsite mempertahankan `sale_price` yang ada.
     4. Validasi `quantity = 0` diterima di Toko.
   - Jalankan `php artisan test` dan laporkan ringkasan file, hasil test, serta QA manual yang perlu dicek di browser.
````

---

## C. Prompt Eksekusi Fase 2 — Modal Atur Stok, Endpoint Atomik & Visibilitas Live

Gunakan setelah Fase 1 selesai dan seluruh test hijau.

````markdown
Anda adalah Senior Full-Stack Laravel 11 & UI/UX Engineer. Eksekusi **hanya FASE 2** pada repositori Linkan.ID sesuai `docs/analisis-ux-toko-microsite-stok.md`. Pastikan Fase 1 sudah selesai dan jangan merusak perilaku yang sudah ada.

### Tujuan Utama
Memisahkan aksi **Atur Stok** dari form **Edit Info Produk** menggunakan 1 endpoint atomik ringan dan 1 modal reusable, sekaligus menampilkan status stok live di seluruh titik keputusan (Toko, Detail Toko, Header Blok Microsite, Picker "Pilih dari Toko", dan deep-link notifikasi stok habis).

### Spesifikasi Teknis Wajib
1. **Endpoint Backend Atomik**
   - Route: `POST /admin/digital-products/{id}/adjust-stock` (`name: admin.digital-products.adjust-stock`) di `routes/web/admin_seller.php`.
   - FormRequest: `app/Http/Requests/AdjustDigitalProductStockRequest.php` (`has_quantity_limit`, `mode` in `add,subtract,set`, `amount` int `0..10000000`, `reason` nullable string `max:255`).
   - Service: `DigitalProductService::adjustStockStandalone(int $productId, int $userId, array $payload): array` di dalam `DB::transaction()` + `lockForUpdate()`.
   - Aturan:
     - `subtract` > stok saat ini → `ValidationException` (HTTP 422).
     - `add` > 10.000.000 → `ValidationException` (HTTP 422).
     - `set` (opname) → hitung `delta = after - before` dan simpan.
     - Restock `0 → >0` → hapus `notification_reads` untuk `oos_{id}`.
     - Toggle `Terbatas` ↔ `Tak Terbatas` ditangani aman.
     - Return JSON lengkap: `success`, `product_id`, `has_quantity_limit`, `stock_before`, `stock_after`, `delta`, `mode`, `status` (`unlimited`|`in_stock`|`low_stock`|`out_of_stock`), `label`, `restocked_from_zero`, `message`.

2. **Satu Komponen Modal Reusable "Atur Stok"**
   - Blade: `resources/views/admin_seller/partials/_stock-adjust-modal.blade.php`
   - JS: `public/js/admin/stock-adjust-modal.js`
   - UI wajib: preview **Stok Saat Ini → Stok Akhir**, 3 tab (`+ Tambah`, `- Kurangi`, `= Opname`), stepper `- / +`, quick pills kontekstual (`[+1][+5][+10][+25][Reset]` atau `[-1][-5][-10][Habiskan (N)][Reset]`), validasi inline merah & disable Simpan jika melebihi stok, input catatan opsional, dan konfirmasi ringan saat beralih *Terbatas → Tak Terbatas*.
   - Setelah sukses simpan, dispatch event `stock:updated` agar UI sekitar terupdate tanpa full page reload, dan tampilkan toast sukses (khusus `restocked_from_zero`: *"Stok diperbarui (0 → X pcs). Produk kembali dapat dibeli di Toko & semua microsite."*).

3. **Visibilitas Stok Live & Keamanan DOM**
   - **Toko (`DigitalProductController::index()` & `digital-products/index.blade.php`):** badge stok di sudut kiri atas gambar (tanpa hover), badge `N microsite` (hitung via 1 query batch, tanpa N+1), tombol `Atur Stok`, dan chip filter (`Semua`, `Stok Menipis`, `Stok Habis`, `Tak Terbatas`, `Belum Dipasang`).
   - **Detail Toko (`show.blade.php`):** tombol `Atur Stok` di samping `Edit Produk` + daftar link **"Dipasang di Microsite"**.
   - **Editor Microsite:** badge stok live di header blok produk saat collapsed (klik langsung membuka modal `Atur Stok`).
   - **Picker "Pilih dari Toko" (`MicrositeController::index()` & `digital-product-wizard.js`):** sertakan `has_quantity_limit`, `quantity`, dan `microsite_count`. **Wajib ganti `innerHTML` pada `product.title` / `product.price` menjadi `textContent`** (anti XSS). Produk stok `0` tetap bisa ditambah dengan badge merah `Stok Habis (0)` + toast pengingat. Jadikan tab "Pilih dari Toko" sebagai default.
   - **Deep-link Notifikasi (`DashboardService.php`):** tambahkan query param `adjust_stock={product_id}` pada URL notifikasi `out_of_stock` dan buka modal otomatis saat parameter itu hadir di halaman tujuan.
   - **Penyatuan Field Form Toko:** selaraskan input `sale_price_raw`, `pricing_type` (PWYW menggantikan `pay_what_want` yatim), dan `is_scheduled` (`start_time`, `end_time`) tanpa merusak data existing.

4. **Test & Verifikasi**
   - Tambahkan Feature test untuk endpoint `adjust-stock` (semua mode, error 422, ownership 404, reset `oos_{id}`), data picker `$existingProducts`, dan deep-link `DashboardService`.
   - Jalankan `php artisan test` dan laporkan hasilnya dengan format standar.
````

---

## D. Prompt Eksekusi Fase 3 — Riwayat Stok & Pivot Multi-Microsite

Gunakan setelah Fase 2 selesai dan terverifikasi.

````markdown
Anda adalah Senior Backend & Database Architect (Laravel 11). Eksekusi **hanya FASE 3** pada repositori Linkan.ID sesuai `docs/analisis-ux-toko-microsite-stok.md`.

### Tujuan Utama
Menambahkan audit trail perubahan stok (`product_stock_logs`) dan migrasi bertahap referensi produk di microsite ke tabel pivot (`appearance_product`) sehingga toggle visibilitas produk benar-benar bersifat lokal per microsite.

### Spesifikasi Teknis Wajib
1. **Tabel & Audit Log `product_stock_logs`**
   - Migration `create_product_stock_logs_table`:
     - `id`, `product_id` (FK ke `digital_products`), `actor_id` (nullable FK ke `users`), `type` (`increment`, `decrement`, `set`, `sale`), `delta` (signed integer), `before_qty` (nullable integer), `after_qty` (nullable integer), `reason` (nullable string 255), `reference_id` (nullable string 100), `created_at` (index `['product_id', 'created_at']`).
   - Model `App\Models\ProductStockLog` + relasi `DigitalProduct::stockLogs()`.
   - Rekam log atomik di dalam transaksi yang sama pada:
     - `DigitalProductService::adjustStockStandalone()` & `applyStockAdjustment()`
     - `CheckoutService` saat stok dikurangi karena pembelian sukses (`type = 'sale'`, `actor_id = null`, `reference_id = order/transaction id`).
   - UI: tambahkan tab ke-3 **"Riwayat Stok"** di `resources/views/admin_seller/features/digital-products/show.blade.php` dengan pagination, ikon/warna per tipe, aktor, dan catatan.

2. **Tabel Pivot `appearance_product` (Visibilitas Lokal Per Microsite)**
   - Migration `create_appearance_product_table`:
     - `id`, `appearance_id` (FK cascade), `digital_product_id` (FK cascade), `is_visible` (boolean default `true`), `sort_order` (integer default `0`), timestamps, unique `['appearance_id', 'digital_product_id']`.
     - Sertakan backfill idempoten yang membaca `appearances.blocks_order` untuk setiap `digitalproduct_{id}` (abaikan ID produk yang sudah tidak ada agar tidak melanggar FK constraint).
   - Relasi Eloquent: `Appearance::digitalProducts()` dan `DigitalProduct::appearances()`.
   - Sinkronisasi dual-write selama transisi:
     - `pinExisting`, `destroyDigitalProduct`, dan `reorder` tetap menjaga `blocks_order` **dan** tabel `appearance_product` konsisten.
   - Aktifkan `digitalproduct` di `app/Http/Controllers/AdminSeller/Microsite/ElementVisibilityController.php` dengan membaca parameter `appearance_id` dan memperbarui **`appearance_product.is_visible`** (lokal per microsite, bukan `digital_products.is_active` global).
   - Perbarui `app/Services/AppearanceService.php` agar menyembunyikan produk bila `appearance_product.is_visible === false` di microsite tersebut tanpa memengaruhi microsite lain.
   - Perbarui query badge `N microsite` dan filter `Belum Dipasang` di Toko menggunakan relasi pivot (`withCount('appearances')`, `doesntHave('appearances')`).

3. **Keamanan Migrasi & Test**
   - Pastikan migration punya `down()` yang bersih dan backfill tahan terhadap data `blocks_order` yang rusak/kosong/berisi produk yang sudah dihapus.
   - Tambahkan Feature test untuk:
     1. Log tercatat akurat saat `add`, `subtract`, `set`, dan `sale` (checkout).
     2. Toggle visibilitas di Microsite A hanya menyembunyikan di Microsite A, tidak di Microsite B dan tidak mengubah `digital_products.is_active`.
     3. Backfill pivot berjalan idempoten dan melewati ID yatim tanpa error.
   - Jalankan `php artisan migrate:fresh --seed` hanya jika diminta; default cukup `php artisan test` (yang memakai DB test) dan laporkan hasilnya.
````

---

## E. Prompt Audit & Verifikasi Pasca-Eksekusi

Jalankan prompt *read-only* ini di sesi terpisah setelah satu atau semua fase selesai untuk melakukan review independen.

````markdown
Bertindaklah sebagai **Senior Code Reviewer & QA Engineer (read-only)**. Jangan mengubah file apa pun.
Periksa git diff / perubahan terbaru di repositori Linkan.ID terhadap `docs/analisis-ux-toko-microsite-stok.md`.

### Checklist Audit Wajib
1. **Keamanan Data:** Apakah masih ada jalur di Toko atau Microsite yang menghapus `sale_price`, `has_quantity_limit`, `quantity`, atau master `DigitalProduct` + file storage secara diam-diam?
2. **Atomisitas & Concurrency:** Apakah semua penyesuaian stok memakai `DB::transaction()` + `lockForUpdate()`, menolak nilai negatif (422), dan membersihkan `notification_reads` (`oos_{id}`) saat restock dari `0` → `>0`?
3. **Otorisasi & Keamanan Frontend:** Apakah endpoint `adjust-stock` dan `toggleVisibility` memvalidasi kepemilikan `user_id`? Apakah picker `renderTokoProductList` bebas dari XSS (`textContent` / escaping)?
4. **Konsistensi UX & Microcopy:** Apakah badge stok live konsisten warna & labelnya (Hijau >5, Kuning 1–5, Merah 0, Abu ∞) di Toko, Detail Toko, Header Blok Microsite, Picker, dan Publik? Apakah tombol di Microsite memakai istilah **"Lepas dari Microsite"**?
5. **Skala & Performa:** Apakah ada N+1 query saat menghitung `N microsite` di halaman Toko atau picker Microsite?
6. **Test Coverage:** Apakah ada test yang gagal, dilewati, atau belum menutupi edge case penting?

### Format Output
Kembalikan:
- **Status Akhir:** `LULUS` | `LULUS DENGAN CATATAN` | `PERLU PERBAIKAN`
- **Tabel Temuan:** `[Severity (Kritis/Tinggi/Sedang/Rendah) | File:Baris | Masalah | Rekomendasi Fix]`
- **Daftar QA Manual Browser (5–8 skenario pendek)** yang wajib dicoba manusia sebelum merge.
````

---

## KPI & Kriteria Keberhasilan Keseluruhan

| Aspek | Indikator Terukur (Definition of Done) |
|---|---|
| **Keamanan Data** | 0 kasus `sale_price`, `has_quantity_limit`, `quantity`, atau master `digital_products` terhapus saat edit/hapus dari sisi berlawanan |
| **Integritas Stok** | 100% perubahan stok melalui `DB::transaction` + `lockForUpdate()`, HTTP 422 pada stok negatif, dan `oos_{id}` terhapus saat restock `0 → >0` |
| **Visibilitas** | Status stok live + jumlah microsite tampil tanpa hover di Grid Toko, Detail Toko, Header Blok Microsite (collapsed), dan Picker "Pilih dari Toko" |
| **Kecepatan Aksi** | Seller dapat menambah/mengurangi/opname stok dalam ≤ 3 klik dari Toko, Microsite, maupun deep-link notifikasi tanpa melewati wizard 3 langkah |
| **Keamanan Web** | Semua endpoint memverifikasi kepemilikan `user_id`; rendering picker bebas dari `innerHTML` teks user |
| **Regresi** | `php artisan test` hijau (100% pass) pada akhir setiap fase + seluruh test baru untuk risiko Kritis/Tinggi/Sedang lulus |
