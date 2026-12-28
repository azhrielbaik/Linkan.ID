# Analisis Proyek Linkan.ID & Desain Alur Kolaborasi Payout (Admin Seller ↔ Platform Admin)

> **Tanggal Analisis:** 28 Desember 2026  
> **Branch / Commit Acuan:** `second` (`82c43fb`)  
> **Sifat Analisis:** Read-only terhadap kode sumber aplikasi (mengacu pada kode yang ada saat ini).  
> **Laporan Teknis Ringkas Terkait:** `analysis_outputs/SUMMARY.md`, `analysis_outputs/RISKS.md`, `analysis_outputs/status.json`.

---

## Daftar Isi

1. [Gambaran Umum Proyek](#1-gambaran-umum-proyek)
2. [Arsitektur & Peta Modul](#2-arsitektur--peta-modul)
3. [Kondisi Implementasi Payout Saat Ini](#3-kondisi-implementasi-payout-saat-ini)
4. [Temuan & Risiko pada Fitur Payout Saat Ini](#4-temuan--risiko-pada-fitur-payout-saat-ini)
5. [Saran Desain Alur Payout yang Padu (Admin Seller ↔ Platform Admin)](#5-saran-desain-alur-payout-yang-padu-admin-seller--platform-admin)
6. [Rekomendasi Perubahan Database & Model](#6-rekomendasi-perubahan-database--model)
7. [Matriks Rute, RBAC, dan Validasi](#7-matriks-rute-rbac-dan-validasi)
8. [Matriks Notifikasi Realtime & Email Dua Arah](#8-matriks-notifikasi-realtime--email-dua-arah)
9. [Penanganan Edge Case & Keamanan](#9-penanganan-edge-case--keamanan)
10. [Rekomendasi UI/UX Dua Dashboard](#10-rekomendasi-uiux-dua-dashboard)
11. [Rencana Implementasi Bertahap & Checklist Pengujian](#11-rencana-implementasi-bertahap--checklist-pengujian)

---

## 1. Gambaran Umum Proyek

**Linkan.ID** adalah platform *creator commerce* Indonesia yang menggabungkan:
- **Microsite Builder** (`linkan.id/{username}`) dengan 6 tipe elemen modular (teks, gambar, video, divider, sosial media, produk digital).
- **Toko Produk Digital** dengan checkout **Midtrans Snap** (QRIS, GoPay, VA, dll.), manajemen stok (`ProductStockLog`), ulasan berbasis token (`ProductReview`), dan pengiriman produk otomatis via queue (`SendDigitalProductEmailJob`).
- **Shortlink & Analitik** dengan proteksi kata sandi, masa berlaku, pelacakan klik, perangkat, dan lokasi.
- **Sistem Kepercayaan & Governance** berupa pengaduan sengketa/refund publik (`Dispute`), tiket bantuan (`SupportTicket`), moderasi/verifikasi produk, suspensi & banding akun (`SuspensionAppeal`), serta audit log terstruktur.
- **Backoffice Multi-Role** untuk dua aktor utama: **Admin Seller** (`/{locale}/admin/*`) dan **Platform Admin** (`/{locale}/platform-admin/*`) dengan **RBAC granular**.

### Tech Stack Utama

| Layer | Teknologi |
| :--- | :--- |
| **Backend** | Laravel 11.x (`^11.31`), PHP 8.2+ |
| **Frontend** | Blade, Tailwind CSS 3.4, Vite 6, Laravel Echo + Pusher JS |
| **Realtime** | Laravel Reverb (`^1.0`) |
| **Payment Gateway** | Midtrans Snap (`midtrans/midtrans-php ^2.6`) |
| **Media & Auth** | Intervention Image v3, Laravel Socialite (Google OAuth) |
| **Observability** | Structured JSON Logging (`StructuredJsonFormatter`, `SanitizeSensitiveDataProcessor`, `AssignRequestId`) |
| **Testing** | PHPUnit 11 (`tests/Feature`, `tests/Unit`), Vitest 5 (`tests/js`), Playwright 1.64 (`tests/e2e`) |

---

## 2. Arsitektur & Peta Modul

Linkan.ID menerapkan **Clean Service-Layer Architecture** dengan pemisahan layer yang jelas:

```mermaid
flowchart LR
    subgraph Client["Pengguna & Aktor"]
        Public["Pembeli / Pengunjung"]
        Seller["Admin Seller"]
        Platform["Platform Admin (RBAC)"]
    end

    subgraph Routing["Routing Bilingual ({locale}: id|en)"]
        RPublic["routes/web/public.php"]
        RAuth["routes/web/auth.php"]
        RSeller["routes/web/admin_seller.php"]
        RPlatform["routes/web/platform_admin.php"]
        RCallback["POST /midtrans/callback"]
    end

    subgraph Middleware["Middleware Stack"]
        MW["AssignRequestId → Localization → CheckSuspended → LogHttpRequests"]
        MWAdmin["auth → platform.admin → admin.timeout → permission:*"]
    end

    subgraph Core["Controllers & Services"]
        CSeller["AdminSeller/* Controllers & Services"]
        CPlatform["PlatformAdmin/* Controllers & Services"]
        CCheckout["CheckoutService & Jobs"]
    end

    subgraph Infra["Persistence & Realtime"]
        DB[("Database (SQLite / MySQL)")]
        Reverb["Laravel Reverb (Private Channels)"]
        Log["Structured Audit & Payment Logs"]
    end

    Public --> RPublic --> MW --> CCheckout
    Public --> RCallback --> CCheckout
    Seller --> RSeller --> MW --> CSeller
    Platform --> RPlatform --> MWAdmin --> CPlatform

    CSeller --> DB
    CPlatform --> DB
    CCheckout --> DB
    CSeller --> Reverb
    CPlatform --> Reverb
    CSeller --> Log
    CPlatform --> Log
    CCheckout --> Log
```

### Struktur Direktori Kunci

| Bagian | Lokasi | Tanggung Jawab |
| :--- | :--- | :--- |
| **Routing** | `routes/web.php`, `routes/web/*.php` | Prefix `{locale}` (`id\|en`), fallback redirect GET tanpa locale, webhook `/midtrans/callback`, catch-all `/{username}` paling akhir. |
| **Middleware** | `app/Http/Middleware/` | `CheckSuspended` (mengunci fitur seller tersuspend), `PlatformAdminMiddleware`, `PermissionMiddleware`, `AdminIdleTimeout`, `AssignRequestId`. |
| **Seller Controllers** | `app/Http/Controllers/AdminSeller/` | Dashboard, Microsite (+ sub-namespace `Microsite/`), DigitalProduct, Order, Payout, Shortlink, Statistic, Account, Setting, SupportTicket. |
| **Platform Controllers** | `app/Http/Controllers/PlatformAdmin/` | Dashboard, Verifikasi, ProductManagement, PayoutManagement, DisputeManagement, UserManagement, SupportTicketManagement, AdminManagement, Setting, Log, ReportExport. |
| **Services** | `app/Services/` | `AdminSeller/PayoutService`, `AdminSeller/DashboardService`, `AdminSeller/OrderService`, `CheckoutService`, `PlatformAdmin/PlatformNotificationService`, `PlatformAdmin/CommissionExportService`, `ActivityLogger`. |
| **RBAC** | `database/seeders/RbacSeeder.php` | 7 role platform (`admin_platform`, `admin_content`, `admin_verification`, `admin_user`, `admin_finance`, `admin_support`, `admin_emergency`) dengan 28 permission granular. |
| **Realtime Channels** | `routes/channels.php` | `admin-notifications` (`PlatformNotificationEvent`) dan `seller-notifications.{id}` (`SellerNotificationEvent`). |

---

## 3. Kondisi Implementasi Payout Saat Ini

Fondasi fitur payout sudah tersedia di kedua sisi dashboard:

### 3.1. Sisi Admin Seller
- **Controller:** `app/Http/Controllers/AdminSeller/PayoutController.php`
- **Service:** `app/Services/AdminSeller/PayoutService.php`
- **Form Requests:** `PayoutWithdrawRequest.php`, `SavePayoutMethodRequest.php`
- **Routes (`routes/web/admin_seller.php`):**
  - `GET /admin/payout` — Ringkasan saldo, `totalEarnings`, `totalWithdrawn`, `frozenDisputeAmount`, status `freeze_payouts`, 10 riwayat terakhir.
  - `GET /admin/payout/method` & `POST /admin/payout/method` — Menyimpan **1 rekening/metode pencairan** di `user_payout_details` (`Bank`, `DANA`, `ShopeePay`).
  - `GET /admin/payout/withdraw` & `POST /admin/payout/withdraw` (`throttle:6,1`) — Mengajukan penarikan dengan `lockForUpdate()` pada `users`, langsung mengurangi `users.balance` sebesar `gross_amount`, lalu menyimpan record `payout_transactions` berstatus `pending`.
  - `GET /admin/payout/history` — Daftar riwayat penarikan seller.

### 3.2. Sisi Platform Admin
- **Controller:** `app/Http/Controllers/PlatformAdmin/PayoutManagementController.php`
- **View & JS:** `resources/views/platformadmin/payouts.blade.php`, `public/js/platform/payouts.js`
- **Routes (`routes/web/platform_admin.php`):**
  - `GET /platform-admin/payouts` (`permission:payouts.view`) — Daftar & filter tab (`all`, `pending`, `approved`, `rejected`), pencarian, filter metode & tanggal, ringkasan statistik.
  - `POST /platform-admin/payouts/{id}/approve` (`permission:payouts.approve`, `throttle:15,1`) — Cek `freeze_payouts`, verifikasi password admin, `lockForUpdate()` pada `payout_transactions`, ubah status menjadi `approved`, catat komisi di `platform_commissions`, dan `increment('balance', $commission)` ke akun admin yang menyetujui.
  - `POST /platform-admin/payouts/{id}/reject` (`permission:payouts.reject`, `throttle:15,1`) — Wajib `rejection_reason`, `lockForUpdate()`, ubah status menjadi `rejected`, lalu mengembalikan `gross_amount` ke `users.balance` seller.

### 3.3. Pengaturan Platform Terkait Payout (`platform_settings`)
- `platform_commission_percent` (default: `5`)
- `min_withdraw_amount` (default: `10000`)
- `freeze_payouts` (default: `0`)
- `freeze_payouts_message` (pesan pengumuman saat layanan penarikan dibekukan)

---

## 4. Temuan & Risiko pada Fitur Payout Saat Ini

Berikut temuan konkret dari inspeksi kode yang memengaruhi kehandalan dan keterpaduan antara Admin Seller dan Platform Admin:

| # | Prioritas | Temuan | Lokasi | Dampak |
| :-: | :--- | :--- | :--- | :--- |
| 1 | **Tinggi** | **Inkonsistensi rumus saldo & *self-healing* pada GET** | `PayoutService.php` vs `DashboardService.php` | `PayoutService` memasukkan transaksi `disputed` lalu mengurangi `frozenDisputeAmount`; `DashboardService` hanya mengambil `success` dan **tidak** mengurangi `frozenDisputeAmount`. Keduanya menulis ulang `users.balance` saat request `GET`, sehingga angka saldo bisa saling menimpa saat ada sengketa aktif. |
| 2 | **Tinggi** *(heuristik)* | **URL form Approve/Reject tanpa prefix `{locale}`** | `resources/views/platformadmin/payouts.blade.php`, `public/js/platform/payouts.js`, `routes/web.php` | `payoutsBaseUrl` memakai `url('platform-admin/payouts')` tanpa `/{locale}/`. Di `routes/web.php`, fallback tanpa locale hanya mendukung `GET`, bukan `POST` — berisiko gagal saat submit modal approve/reject. Perlu diverifikasi melalui pengujian. |
| 3 | **Sedang-Tinggi** | **Notifikasi seller tidak realtime & salah label `pending`** | `app/Models/PayoutTransaction.php`, `DashboardService.php` | `PayoutTransaction::boot()` hanya me-broadcast `PlatformNotificationEvent`, belum `SellerNotificationEvent`. Di `DashboardService::fetchSellerNotificationsData()`, status selain `completed/success/approved` langsung diberi label `rejected` ("Penarikan Dana Gagal / ditolak"), termasuk status `pending`. |
| 4 | **Sedang** | **Validasi & input rekening belum diambil dari snapshot server** | `PayoutController.php`, `PayoutWithdrawRequest.php`, `PayoutService.php` | Controller meneruskan `$request->all()` ke service. `PayoutWithdrawRequest` belum memvalidasi `bank_name`, dan detail rekening (`account_detail`, `account_name`, `method`, `bank_name`) masih dipercaya dari input form, bukan snapshot `user_payout_details` di server. |
| 5 | **Sedang** | **Komisi ditambahkan ke `users.balance` admin individu** | `PayoutManagementController.php` (`approve()`) | `DB::table('users')->where('id', $adminId)->increment('balance', $commission)` memecah saldo komisi ke masing-masing akun admin yang menekan *Approve* (masalah saat RBAC punya beberapa `admin_finance` / `admin_platform`). |
| 6 | **Sedang** | **Status terlalu datar & tanpa bukti transfer / audit timeline** | Skema `payout_transactions` | Hanya mengenal `pending` → `approved` / `rejected`. Belum ada `payout_code`, tahap `processing`, `on_hold`, `cancelled`, upload bukti transfer (`transfer_proof`), nomor referensi bank (`reference_number`), catatan ke seller, maupun histori perubahan status. |
| 7 | **Rendah** | **Kontradiksi dokumentasi vs implementasi komisi** | `README.md` vs `PayoutService.php` | `README.md` menyatakan komisi **0%** (langsung ke Midtrans seller), sedangkan implementasi memakai default **5%** dengan sistem *pooled balance* dan payout manual melalui Platform Admin. |
| 8 | **Rendah-Sedang** | **Cakupan pengujian payout belum end-to-end** | `tests/Feature/PayoutTest.php` | Baru menguji akses halaman & perhitungan sengketa dasar di sisi seller. Belum menguji alur lengkap approve/reject, concurrency double-approve, RBAC finance, dan broadcast notifikasi dua arah. |

---

## 5. Saran Desain Alur Payout yang Padu (Admin Seller ↔ Platform Admin)

Tujuan desain ini adalah membuat **Admin Seller** dan **Platform Admin** bekerja pada satu *lifecycle* payout yang sama, jelas batas kewenangannya, transparan tanpa perlu komunikasi manual di luar aplikasi, dan aman secara finansial.

### 5.1. State Machine Status Payout

```mermaid
stateDiagram-v2
    [*] --> pending : Seller mengajukan penarikan\n(saldo gross di-hold)

    pending --> cancelled : Seller membatalkan\n(sebelum diproses admin,\nsaldo dikembalikan)
    pending --> processing : Admin mulai menangani\n(lock agar tidak double-process)
    pending --> on_hold : Admin menahan sementara\n(audit / sengketa aktif + alasan)
    pending --> rejected : Admin menolak\n(alasan wajib, saldo kembali)

    on_hold --> processing : Hold selesai, lanjut transfer
    on_hold --> rejected : Gagal verifikasi / fraud\n(alasan wajib, saldo kembali)

    processing --> completed : Admin konfirmasi transfer\n(wajib password, no. ref,\n& bukti transfer)
    processing --> on_hold : Kendala bank / perlu cek ulang
    processing --> rejected : Transfer gagal / rekening bermasalah\n(alasan wajib, saldo kembali)

    completed --> [*]
    rejected --> [*]
    cancelled --> [*]
```

> **Catatan Penerapan:** Jika ingin versi yang lebih ringkas terlebih dahulu (mis. untuk tahap awal/PKL), cukup terapkan **5 status inti**: `pending` → `processing` → `completed` / `rejected` + `cancelled`, lalu tambahkan `on_hold` pada iterasi berikutnya.

### 5.2. Alur Kolaborasi End-to-End (Sequence Diagram)

```mermaid
sequenceDiagram
    actor Seller as Admin Seller
    participant App as Linkan.ID Backend
    participant DB as Database (Tx + Lock)
    participant RT as Reverb Realtime & Email
    actor Admin as Admin Keuangan / Platform

    Seller->>App: 1. Simpan / perbarui rekening (user_payout_details)
    App->>DB: Simpan rekening + catat waktu perubahan terakhir
    App->>RT: Kirim email notifikasi keamanan perubahan rekening

    Seller->>App: 2. Ajukan penarikan (nominal gross + konfirmasi keamanan)
    App->>DB: Transaction + lockForUpdate(users)<br/>Hitung saldo via SellerBalanceService<br/>Snapshot rekening dari user_payout_details<br/>Insert payout_transactions (pending) + payout_status_logs<br/>Hold saldo (decrement available)
    App->>RT: Broadcast PlatformNotificationEvent<br/>Broadcast SellerNotificationEvent ("Menunggu Verifikasi")<br/>Kirim email konfirmasi pengajuan ke Seller

    opt Seller membatalkan saat status masih pending
        Seller->>App: Batalkan pengajuan (#PAY-...)
        App->>DB: Lock payout -> pastikan status == pending<br/>Ubah ke cancelled + kembalikan saldo + log status
        App->>RT: Notifikasi ke Admin Platform & Seller
    end

    Admin->>App: 3. Buka daftar payout & cek panel risiko seller<br/>(status suspend, dispute aktif, ubah rekening <24 jam, rekonsiliasi saldo)
    Admin->>App: 4. Klik "Mulai Proses" (pending -> processing)
    App->>DB: Lock payout -> update status=processing, processed_by, processing_at<br/>Catat payout_status_logs
    App->>RT: Broadcast SellerNotificationEvent ("Sedang Diproses Tim Keuangan")

    alt Transfer Berhasil
        Admin->>App: 5a. Konfirmasi Selesai<br/>(password admin + reference_number + upload transfer_proof)
        App->>DB: Lock payout -> update status=completed, completed_at<br/>Insert platform_commissions (UNIQUE payout_id)<br/>Catat payout_status_logs & ActivityLogger
        App->>RT: Broadcast SellerNotificationEvent ("Transfer Selesai")<br/>Kirim email struk + tautan bukti transfer ke Seller
    else Transfer Gagal / Ditolak
        Admin->>App: 5b. Tolak Pengajuan (wajib rejection_reason)
        App->>DB: Lock payout -> update status=rejected, rejection_reason<br/>Kembalikan gross_amount ke saldo seller<br/>Catat payout_status_logs & ActivityLogger
        App->>RT: Broadcast SellerNotificationEvent ("Ditolak + alasan")<br/>Kirim email penolakan + tombol "Perbaiki Rekening / Ajukan Ulang"
    else Perlu Verifikasi Tambahan
        Admin->>App: 5c. Tahan Pengajuan (status=on_hold + admin_notes)
        App->>DB: Lock payout -> update status=on_hold + log status
        App->>RT: Broadcast SellerNotificationEvent ("Ditahan Sementara + catatan")
    end

    Seller->>App: 6. Lihat detail, timeline, unduh bukti transfer,<br/>atau klik "Tanya Admin" (prefill SupportTicket dgn payout_code)
```

### 5.3. Pembagian Peran & Kewenangan

| Tahap | Admin Seller | Platform Admin (`admin_finance` / `admin_platform`) | Sistem Otomatis |
| :--- | :--- | :--- | :--- |
| **Setup Rekening** | Tambah/ubah metode Bank, DANA, ShopeePay. | Melihat snapshot rekening pada detail payout (read-only). | Kirim email keamanan saat rekening diubah; opsional cooldown 24 jam. |
| **Pengajuan (`pending`)** | Input nominal gross, lihat estimasi net setelah komisi, konfirmasi keamanan. | Menerima notifikasi realtime & melihat antrean payout. | Snapshot rekening dari DB, generate `payout_code`, tahan saldo, tulis `payout_status_logs`, broadcast dua arah. |
| **Pembatalan (`cancelled`)** | Boleh membatalkan **hanya** saat status masih `pending`. | Menerima pembaruan bahwa antrean dibatalkan. | Kembalikan saldo gross & catat log. |
| **Klaim Proses (`processing`)** | Hanya memantau status (tombol batal terkunci). | Mengklaim & mengunci payout agar tidak ditangani ganda oleh admin lain. | Simpan `processed_by` & `processing_at`, notifikasi ke seller. |
| **Penahanan (`on_hold`)** | Melihat alasan penahanan & dapat membuka tiket bantuan terkait. | Menahan jika ada sengketa/audit/kejanggalan rekening. | Tetap menahan saldo, notifikasi + catatan admin ke seller. |
| **Penyelesaian (`completed`)** | Melihat nomor referensi & mengunduh bukti transfer. | Konfirmasi dengan password admin + `reference_number` + `transfer_proof`. | Catat komisi di `platform_commissions` (`UNIQUE payout_id`), kirim email struk. |
| **Penolakan (`rejected`)** | Melihat alasan penolakan, memperbaiki rekening, atau mengajukan ulang. | Wajib mengisi `rejection_reason` (bisa dari template cepat). | Kembalikan saldo gross, tulis audit log, kirim notifikasi & email. |

---

## 6. Rekomendasi Perubahan Database & Model

### 6.1. Entity Relationship Diagram (Target)

```mermaid
erDiagram
    USERS ||--o| USER_PAYOUT_DETAILS : "memiliki"
    USERS ||--o{ PAYOUT_TRANSACTIONS : "mengajukan (user_id)"
    USERS ||--o{ PAYOUT_TRANSACTIONS : "memproses (processed_by)"
    PAYOUT_TRANSACTIONS ||--o{ PAYOUT_STATUS_LOGS : "memiliki timeline"
    PAYOUT_TRANSACTIONS ||--o| PLATFORM_COMMISSIONS : "menghasilkan (payout_id UNIQUE)"
    PAYOUT_TRANSACTIONS ||--o{ SUPPORT_TICKETS : "direferensikan (opsional)"
    USERS ||--o{ DISPUTES : "terkait sengketa (seller_id)"

    PAYOUT_TRANSACTIONS {
        bigint id PK
        string payout_code UK "PAY-YYYYMMDD-XXXX"
        bigint user_id FK
        decimal amount "15,2 (net diterima seller)"
        decimal gross_amount "15,2 (dipotong dari saldo)"
        decimal commission "15,2"
        decimal commission_percent "5,2 (snapshot saat pengajuan)"
        string method "Bank | DANA | ShopeePay"
        string bank_name "nullable"
        string account_name
        string account_number
        string status "pending|processing|on_hold|completed|rejected|cancelled"
        string reference_number "nullable (no. ref bank)"
        string transfer_proof "nullable (path disk privat)"
        text rejection_reason "nullable"
        text admin_notes "nullable (catatan ke seller)"
        bigint processed_by FK "nullable"
        timestamp processing_at "nullable"
        timestamp completed_at "nullable"
        timestamp cancelled_at "nullable"
        timestamp processed_at "nullable"
        timestamps created_updated
    }

    PAYOUT_STATUS_LOGS {
        bigint id PK
        bigint payout_id FK
        string from_status "nullable"
        string to_status
        bigint actor_id FK
        string actor_role "admin_seller | admin_finance | ..."
        text note "nullable"
        timestamp created_at
    }

    PLATFORM_COMMISSIONS {
        bigint id PK
        bigint payout_id FK "UNIQUE (cegah dobel komisi)"
        bigint seller_id FK
        bigint platform_admin_id FK
        decimal amount "15,2 (gross)"
        decimal commission "15,2"
        timestamps created_updated
    }
```

### 6.2. Prinsip Penting Skema & Kompatibilitas
1. **Snapshot `commission_percent` saat pengajuan**: Jika admin mengubah `platform_commission_percent` dari 5% ke 7% saat payout masih `pending`, nilai komisi pengajuan lama tetap konsisten.
2. **Constraint `UNIQUE (payout_id)` pada `platform_commissions`**: Menjamin secara level database bahwa satu payout tidak mungkin menghasilkan dua catatan komisi.
3. **Pisahkan `platform_commissions` dari `users.balance` admin**: Laporan pendapatan platform di `CommissionExportService` & `PlatformDashboardService` sudah membaca dari `platform_commissions`, sehingga akun admin tidak perlu menyimpan saldo komisi pribadi.
4. **Disk privat untuk `transfer_proof`**: Simpan file bukti transfer pada disk lokal privat (`local` / non-public) dan sajikan lewat endpoint berotorisasi (`admin` dengan `payouts.view`, atau `seller` pemilik `payout.user_id`).
5. **Satu Sumber Kebenaran Saldo (`SellerBalanceService`)**:
   ```text
   total_earnings       = SUM(transactions.total_price) WHERE status IN ('success', 'disputed')
   total_settled_payout = SUM(COALESCE(gross_amount, amount)) WHERE status IN ('approved', 'completed')
   total_held_payout    = SUM(COALESCE(gross_amount, amount)) WHERE status IN ('pending', 'processing', 'on_hold')
   frozen_dispute       = SUM(disputes.amount) WHERE status IN ('pending', 'under_review')
   available_balance    = MAX(0, total_earnings - total_settled_payout - total_held_payout - frozen_dispute)
   ```
   > **Catatan Kompatibilitas:** Tetap dukung status lama `'approved'` dalam query agregasi agar data historis tidak rusak (atau migrasikan record `'approved'` lama menjadi `'completed'`).

---

## 7. Matriks Rute, RBAC, dan Validasi

### 7.1. Rute Admin Seller (`/{locale}/admin/payout/*`)

| Method | URI | Nama Rute | Keterangan |
| :--- | :--- | :--- | :--- |
| `GET` | `/admin/payout` | `admin.payout.index` | Ringkasan saldo (Tersedia, Di-hold, Tertahan Sengketa) + riwayat singkat. |
| `GET` | `/admin/payout/method` | `admin.payout.method` | Form kelola rekening tujuan. |
| `POST` | `/admin/payout/method` | `admin.payout.method.save` | Simpan rekening (`bank_name` wajib jika `method_type === 'Bank'`). |
| `GET` | `/admin/payout/withdraw` | `admin.payout.withdraw` | Form penarikan + kalkulasi komisi real-time. |
| `POST` | `/admin/payout/withdraw` | `admin.payout.withdraw.process` | Ajukan penarikan (`throttle:6,1`). Pakai `$request->validated()` + snapshot DB. |
| `POST` | `/admin/payout/{id}/cancel` | `admin.payout.cancel` | *(Baru)* Batalkan pengajuan milik sendiri saat status `pending`. |
| `GET` | `/admin/payout/{id}` | `admin.payout.show` | *(Baru)* Detail payout + timeline `payout_status_logs` + status bukti transfer. |
| `GET` | `/admin/payout/{id}/proof` | `admin.payout.proof` | *(Baru)* Unduh bukti transfer (otorisasi pemilik payout). |
| `GET` | `/admin/payout/history` | `admin.payout.history` | Riwayat lengkap + filter status & tanggal. |

### 7.2. Rute Platform Admin (`/{locale}/platform-admin/payouts/*`)

| Method | URI | Nama Rute | Permission RBAC | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/platform-admin/payouts` | `platform-admin.payouts.index` | `payouts.view` | Antrean & riwayat global + tab per status. |
| `GET` | `/platform-admin/payouts/{id}` | `platform-admin.payouts.show` | `payouts.view` | *(Baru)* Detail payout + kartu indikator risiko seller + timeline. |
| `GET` | `/platform-admin/payouts/{id}/proof` | `platform-admin.payouts.proof` | `payouts.view` | *(Baru)* Lihat/unduh bukti transfer. |
| `POST` | `/platform-admin/payouts/{id}/process` | `platform-admin.payouts.process` | `payouts.approve` *(atau `payouts.process`)* | *(Baru)* Pindah `pending`/`on_hold` → `processing`. |
| `POST` | `/platform-admin/payouts/{id}/hold` | `platform-admin.payouts.hold` | `payouts.reject` *(atau `payouts.hold`)* | *(Baru)* Tahan sementara `on_hold` + alasan wajib. |
| `POST` | `/platform-admin/payouts/{id}/complete` | `platform-admin.payouts.complete` | `payouts.approve` | *(Pembaruan dari `approve`)* Wajib password admin, `reference_number`, & file `transfer_proof` (`jpg,png,pdf`, maks. 5 MB). |
| `POST` | `/platform-admin/payouts/{id}/reject` | `platform-admin.payouts.reject` | `payouts.reject` | Tolak pengajuan + wajib `rejection_reason` + refund saldo seller. |

> **Perbaikan Penting Frontend:** Pada `resources/views/platformadmin/payouts.blade.php`, selalu gunakan `{{ route('platform-admin.payouts.index') }}` (bukan `url('platform-admin/payouts')`) agar setiap request `POST` dari JavaScript menyertakan prefix `{locale}`.

---

## 8. Matriks Notifikasi Realtime & Email Dua Arah

Memanfaatkan infrastruktur Laravel Reverb (`routes/channels.php`) yang **sudah tersedia**:

| Event Transisi | Channel `admin-notifications` | Channel `seller-notifications.{id}` | Email (Queued Job) |
| :--- | :--- | :--- | :--- |
| **Seller ubah rekening** | *(Opsional log keamanan)* | Info perubahan rekening | Email peringatan keamanan ke seller |
| **Seller ajukan (`pending`)** | **"Permintaan Payout Baru"** (`payout_code`, nominal, seller) | **"Pengajuan Menunggu Verifikasi"** *(bukan "Gagal"!)* | Konfirmasi pengajuan ke seller |
| **Seller batal (`cancelled`)** | **"Payout Dibatalkan Seller"** | Konfirmasi pembatalan & saldo kembali | Opsional |
| **Admin mulai proses (`processing`)** | Refresh counter antrean | **"Penarikan Sedang Diproses"** | Opsional |
| **Admin tahan (`on_hold`)** | Refresh counter tab `on_hold` | **"Penarikan Ditahan Sementara"** + catatan | Email pemberitahuan + alasan |
| **Admin selesai (`completed`)** | Refresh counter & total komisi | **"Dana Berhasil Ditransfer"** + no. referensi | Email struk pencairan + info bukti transfer |
| **Admin tolak (`rejected`)** | Refresh counter | **"Penarikan Ditolak"** + alasan & saldo kembali | Email penolakan + tombol perbaiki rekening / ajukan ulang |

---

## 9. Penanganan Edge Case & Keamanan

1. **Race Condition & Double Processing**:
   - Semua transisi status wajib di dalam `DB::transaction()` dan memanggil `lockForUpdate()` pada baris `payout_transactions` (serta `users` saat hold/refund saldo).
   - Validasi transisi status dengan whitelist eksplisit (mis. `completed` hanya valid dari `processing`; `cancelled` hanya valid dari `pending`).
2. **Sengketa Aktif (`Dispute`) Saat Ada Payout `pending`**:
   - Karena `frozenDisputeAmount` dihitung terpisah, pengajuan baru otomatis ditolak jika saldo tersedia kurang.
   - Pada dashboard admin, tampilkan **banner peringatan** jika seller memiliki `disputes` berstatus `pending`/`under_review` agar admin dapat memilih menahan (`on_hold`) payout lama sebelum mentransfer.
3. **Mode Darurat (`freeze_payouts = 1`)**:
   - Blok pengajuan baru di `PayoutController` & `PayoutService`.
   - Blok aksi `complete` (transfer keluar) di Platform Admin, tetapi tetap izinkan `reject` dan `cancelled` agar dana seller tidak terkunci saat pemeliharaan.
4. **Akun Seller Tersuspend**:
   - `CheckSuspended` sudah otomatis mengunci rute `admin.payout.*`. Admin platform tetap bisa melihat payout `pending` milik seller yang tersuspend di tab dengan badge *"Akun Tersuspend"* untuk keputusan `on_hold` atau `rejected`.
5. **Keamanan Perubahan Rekening & Penarikan**:
   - Snapshot `method`, `bank_name`, `account_name`, `account_number` langsung dari `user_payout_details` di server (abaikan field rekening dari request body).
   - Opsional: konfirmasi password akun seller saat submit withdraw dan/atau OTP email (dapat memanfaatkan infrastruktur `AccountVerificationOtp` / `EmailChangeOtp` yang sudah ada).
   - Tandai di layar admin bila rekening baru saja diperbarui `< 24 jam` sebelum tanggal pengajuan.
6. **Validasi Upload Bukti Transfer**:
   - Validasi MIME & ekstensi ketat (`mimes:jpg,jpeg,png,pdf|max:5120`), rename file ke UUID, simpan di storage privat, dan layani dengan `Storage::disk('local')->download(...)` setelah pengecekan otorisasi.
7. **Kualitas Kode & Audit Trail**:
   - Setiap aksi menulis ke `payout_status_logs` (timeline bisnis untuk seller & admin) **dan** `ActivityLogger` (audit teknis platform) tanpa membocorkan nomor rekening penuh di log JSON (`SanitizeSensitiveDataProcessor`).
   - Pastikan seluruh query penulisan tidak dijalankan di request `GET`.

---

## 10. Rekomendasi UI/UX Dua Dashboard

### 10.1. Dashboard Admin Seller (`/admin/payout`)
- **3 Kartu Saldo yang Jelas:**
  1. **Saldo Tersedia** (bisa ditarik sekarang)
  2. **Sedang Diajukan / Diproses** (nominal gross dalam `pending` / `processing` / `on_hold`)
  3. **Tertahan Sengketa** (nominal dari `disputes` aktif, klik → ke daftar pesanan/sengketa)
- **Form Penarikan Transparan:** Live breakdown *Nominal Gross − Komisi (%) = Estimasi Dana Masuk* + preview rekening tujuan (read-only) + tautan *"Ubah Rekening"*.
- **Tabel & Detail Drawer Riwayat:** Menampilkan `payout_code`, badge status berwarna sesuai 6 status, tombol **Batalkan** (khusus `pending`), **Timeline Progres**, **Unduh Bukti Transfer** (khusus `completed`), tombol **Ajukan Ulang** (khusus `rejected`), dan **Tanya Admin** (membuka `SupportTicket` dengan `payout_code` terisi otomatis).

### 10.2. Dashboard Platform Admin (`/platform-admin/payouts`)
- **Tab Antrean Berurutan Sesuai Workflow:** `Menunggu (pending)` · `Diproses (processing)` · `Ditahan (on_hold)` · `Selesai (completed)` · `Ditolak (rejected)` · `Dibatalkan (cancelled)`.
- **Panel Detail & Indikator Risiko Seller:**
  - Status akun (Aktif / Tersuspend), status verifikasi email.
  - Jumlah & nominal sengketa aktif.
  - Peringatan jika rekening tujuan diubah `< 24 jam` lalu.
  - Rekonsiliasi cepat: `Saldo Tercatat` vs `Kalkulasi Ledger`.
- **Modal Aksi Terstruktur:**
  - *Mulai Proses*: tombol 1 klik dengan konfirmasi.
  - *Selesaikan Transfer*: input `reference_number` + drag-and-drop `transfer_proof` + `admin_password`.
  - *Tahan / Tolak*: dropdown template alasan cepat + textarea detail `rejection_reason` / `admin_notes`.
- **Export Laporan:** Tombol ekspor CSV/Excel payout per periode & status (selaras dengan `ReportExportController`).

---

## 11. Rencana Implementasi Bertahap & Checklist Pengujian

### Fase 1 — Perbaikan Fondasi & Sinkronisasi *(Quick Win, Risiko Rendah)*
- [ ] Buat `SellerBalanceService` sebagai satu sumber kebenaran saldo, gunakan di `DashboardService`, `PayoutService`, dan `DisputeManagementController`.
- [ ] Hapus operasi `UPDATE users.balance` dari request `GET`.
- [ ] Perbaiki `payoutsBaseUrl` di `resources/views/platformadmin/payouts.blade.php` agar menyertakan `{locale}`.
- [ ] Perbaiki pemetaan label status `pending` di `DashboardService::fetchSellerNotificationsData()`.
- [ ] Broadcast `SellerNotificationEvent($model->user_id)` di `PayoutTransaction` saat status berubah.
- [ ] Ganti `$request->all()` menjadi `$request->validated()`, validasi `bank_name`, dan ambil snapshot rekening langsung dari `user_payout_details`.
- [ ] Hentikan penambahan komisi ke `users.balance` admin individu; andalkan tabel `platform_commissions`.
- [ ] Selaraskan `README.md` terkait persentase komisi platform (`platform_commission_percent`).

### Fase 2 — Alur Kolaborasi Dua Arah *(Core Enhancement)*
- [ ] Tambahkan migrasi kolom `payout_code`, `commission_percent`, `reference_number`, `transfer_proof`, `admin_notes`, `processing_at`, `completed_at`, `cancelled_at` pada `payout_transactions`.
- [ ] Tambahkan `payout_id` (`UNIQUE`) pada `platform_commissions`.
- [ ] Buat tabel & model `payout_status_logs`.
- [ ] Tambahkan aksi **Seller Cancel** (`pending` → `cancelled`), **Admin Process** (`pending` → `processing`), **Admin Hold** (`on_hold`), dan **Admin Complete** (upload `transfer_proof` + `reference_number`).
- [ ] Sediakan endpoint download bukti transfer berotorisasi & drawer timeline di kedua dashboard.
- [ ] Kirim email transaksional (queued) pada pengajuan, penahanan, penyelesaian, dan penolakan.

### Fase 3 — Keamanan Tambahan & Integrasi Ekosistem *(Opsional)*
- [ ] Konfirmasi password / OTP email seller saat mengajukan payout atau mengganti rekening.
- [ ] Indikator risiko seller & *cooldown* 24 jam setelah perubahan rekening.
- [ ] Integrasi tombol *"Tanya Admin"* dari detail payout ke `SupportTicket` dengan prefill `payout_code`.
- [ ] Export laporan rekonsiliasi payout CSV/Excel.

### Checklist Pengujian Otomatis (`tests/Feature/PayoutTest.php` & RBAC)
- [ ] Konsistensi nilai saldo antara `GET /admin/dashboard` dan `GET /admin/payout` saat ada sengketa aktif.
- [ ] Pengajuan payout memakai snapshot `user_payout_details` (mengabaikan manipulasi input rekening di body request).
- [ ] Transisi valid dan penolakan transisi invalid (`pending` → `completed` langsung ditolak, `processing` → `cancelled` ditolak).
- [ ] Double-approve / double-reject dicegah oleh lock & pengecekan status.
- [ ] `platform_commissions` hanya tercatat 1 kali per payout dan `users.balance` admin tidak bertambah.
- [ ] Akses `transfer_proof` hanya diizinkan untuk seller pemilik atau admin ber-permission `payouts.view` (seller lain mendapat `403`).
- [ ] RBAC: role non-finance (mis. `admin_content`) ditolak `403` saat mengakses endpoint payout admin.
- [ ] `freeze_payouts = 1` memblok pengajuan baru & `complete`, tetapi tidak memblok `reject` / `cancelled`.
- [ ] `SellerNotificationEvent` dan `PlatformNotificationEvent` di-dispatch sesuai matriks notifikasi.
- [ ] Submit form Approve/Reject dengan prefix `{locale}` (`id` dan `en`) berjalan tanpa 404/405.
