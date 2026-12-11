<!DOCTYPE html>
<html lang="{{ App::getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Admin — Platform Admin</title>
    @include('platformadmin.partials.head_assets')
    <link rel="stylesheet" href="{{ asset('css/platform/users.css') }}">
    <link rel="stylesheet" href="{{ asset('css/platform/settings.css') }}">
    <link rel="stylesheet" href="{{ asset('css/platform/admins.css') }}?v={{ file_exists(public_path('css/platform/admins.css')) ? filemtime(public_path('css/platform/admins.css')) : time() }}">
</head>
<body>
    @include('platformadmin.sidebar.sidebarplatform')

    <div class="platform-main">
        <div class="platform-header">
            <div class="platform-header-left">
                <button type="button" class="hamburger-btn" onclick="toggleSidebar()" aria-label="Toggle Sidebar">
                    <i class="fas fa-bars"></i>
                </button>
                <h1>Detail Admin</h1>
            </div>
            <div class="header-right">
                @include('platformadmin.partials.notifications')
                @include('platformadmin.partials.header_profile')
            </div>
        </div>

        <div class="content-wrapper">
            @if(session('success'))
                <div class="admin-alert admin-alert-success">
                    <i class="fas fa-check-circle"></i>
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            @if(session('error'))
                <div class="admin-alert admin-alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <span>{{ session('error') }}</span>
                </div>
            @endif

            @if($errors->any())
                <div class="admin-alert admin-alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <ul>
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <a href="{{ route('platform-admin.admins.index') }}" class="admin-back-link">
                <i class="fas fa-arrow-left"></i> Kembali ke Manajemen Admin
            </a>

            <div class="setting-card admin-detail-card">
                <div class="setting-card-header">
                    <div class="setting-card-icon">
                        <i class="fas fa-user-shield"></i>
                    </div>
                    <div class="setting-card-title-wrap">
                        <h2>{{ $admin->name }}</h2>
                        <p>{{ $admin->email }}</p>
                    </div>
                    <span class="admin-role-badge admin-detail-role">
                        <i class="fas fa-{{ $admin->role === 'admin_platform' ? 'crown' : 'user-shield' }}"></i>
                        {{ $roleLabel }}
                    </span>
                </div>

                <div class="admin-detail-grid">
                    <div class="admin-detail-item">
                        <span>Status Akun</span>
                        <strong class="{{ $admin->platform_admin_is_active ? 'admin-status-active' : 'admin-status-inactive' }}">
                            {{ $admin->platform_admin_is_active ? 'Aktif' : 'Dinonaktifkan' }}
                        </strong>
                    </div>
                    <div class="admin-detail-item">
                        <span>Login Terakhir</span>
                        <strong>{{ $lastLogin?->created_at?->format('d M Y, H:i') ?? '-' }}</strong>
                    </div>
                    <div class="admin-detail-item">
                        <span>Akun Dibuat</span>
                        <strong>{{ $admin->created_at->format('d M Y, H:i') }}</strong>
                    </div>
                    <div class="admin-detail-item">
                        <span>Sesi Aktif</span>
                        <strong>{{ $sessionCount }}</strong>
                    </div>
                </div>
            </div>

            @if($admin->role !== 'admin_platform')
                <div class="setting-card admin-action-card">
                    <div class="setting-card-header">
                        <div class="setting-card-icon">
                            <i class="fas fa-shield-halved"></i>
                        </div>
                        <div class="setting-card-title-wrap">
                            <h2>Aksi Keamanan Admin</h2>
                            <p>Tindakan sensitif memerlukan konfirmasi password Super Admin.</p>
                        </div>
                    </div>

                    <div class="admin-action-grid">
                        <form id="adminStatusForm" action="{{ route('platform-admin.admins.status', $admin->id) }}" method="POST">
                            @csrf
                            <input type="hidden" name="admin_password" id="admin_status_password">
                            <button type="button" class="admin-action-button {{ $admin->platform_admin_is_active ? 'admin-action-danger' : 'admin-action-success' }}"
                                    onclick="openAdminVerificationModal(document.getElementById('adminStatusForm'), '{{ $admin->platform_admin_is_active ? 'menonaktifkan' : 'mengaktifkan' }} akun admin {{ addslashes($admin->name) }}')">
                                <i class="fas fa-{{ $admin->platform_admin_is_active ? 'user-slash' : 'user-check' }}"></i>
                                <span>
                                    <strong>{{ $admin->platform_admin_is_active ? 'Nonaktifkan Admin' : 'Aktifkan Admin' }}</strong>
                                    <small>{{ $admin->platform_admin_is_active ? 'Blokir akses login akun ini.' : 'Izinkan akun ini login kembali.' }}</small>
                                </span>
                            </button>
                        </form>

                        <form id="adminResetPasswordForm" action="{{ route('platform-admin.admins.reset-password', $admin->id) }}" method="POST">
                            @csrf
                            <input type="hidden" name="admin_password" id="admin_reset_password">
                            <button type="button" class="admin-action-button"
                                    onclick="openAdminVerificationModal(document.getElementById('adminResetPasswordForm'), 'mengirim instruksi reset password untuk admin {{ addslashes($admin->name) }}')">
                                <i class="fas fa-key"></i>
                                <span>
                                    <strong>Reset Password</strong>
                                    <small>Kirim instruksi reset password ke email admin.</small>
                                </span>
                            </button>
                        </form>

                        <form id="adminRevokeSessionsForm" action="{{ route('platform-admin.admins.sessions.revoke', $admin->id) }}" method="POST">
                            @csrf
                            <input type="hidden" name="admin_password" id="admin_revoke_sessions_password">
                            <button type="button" class="admin-action-button"
                                    onclick="openAdminVerificationModal(document.getElementById('adminRevokeSessionsForm'), 'mencabut semua sesi admin {{ addslashes($admin->name) }}')">
                                <i class="fas fa-right-from-bracket"></i>
                                <span>
                                    <strong>Cabut Semua Sesi</strong>
                                    <small>Keluar dari seluruh perangkat yang sedang login.</small>
                                </span>
                            </button>
                        </form>
                    </div>
                </div>
            @endif

            <div class="table-card admin-table-card">
                <div class="table-card-header">
                    <h2><i class="fas fa-clock-rotate-left"></i> Riwayat Aktivitas Admin</h2>
                    <a href="{{ route('platform-admin.logs.activity', ['search' => $admin->email]) }}" class="admin-activity-link">
                        Lihat Semua <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Aksi</th>
                                <th>Deskripsi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($activityLogs as $log)
                                <tr>
                                    <td style="white-space: nowrap;">{{ $log->created_at->format('d M Y, H:i') }}</td>
                                    <td><span class="admin-role-badge">{{ $log->action }}</span></td>
                                    <td>{{ $log->description }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="admin-empty-state">Belum ada aktivitas admin.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div id="adminVerificationModal" class="modal" onclick="if(event.target === this) closeAdminVerificationModal()">
        <div class="modal-container">
            <div class="modal-header">
                <h3><i class="fas fa-shield-alt" style="color: #ED842C;"></i> Konfirmasi Password Super Admin</h3>
                <button type="button" class="modal-close" onclick="closeAdminVerificationModal()" aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-body">
                <p class="admin-modal-description">
                    Masukkan password Super Admin untuk memverifikasi tindakan <strong id="adminActionSummary"></strong>.
                </p>
                <div class="form-group admin-modal-password-group">
                    <label for="modal_admin_verification_password">
                        <i class="fas fa-key" style="color: #ED842C;"></i>
                        <span>Password Super Admin</span>
                    </label>
                    <div class="admin-password-input-wrap">
                        <input type="password" id="modal_admin_verification_password" class="form-control"
                               placeholder="Masukkan password Super Admin"
                               onkeydown="if(event.key === 'Enter'){ event.preventDefault(); submitAdminVerification(); }">
                        <button type="button" class="btn-toggle-eye" onclick="toggleAdminVerificationPasswordVisibility()" aria-label="Tampilkan atau sembunyikan password">
                            <i class="fas fa-eye" id="toggleAdminVerificationPasswordIcon"></i>
                        </button>
                    </div>
                    <div id="adminVerificationError" class="admin-password-error"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-modal-cancel" onclick="closeAdminVerificationModal()">Batal</button>
                <button type="button" class="btn-modal-submit-primary" onclick="submitAdminVerification()">
                    <i class="fas fa-lock"></i> Konfirmasi
                </button>
            </div>
        </div>
    </div>

    @vite(['resources/js/app.js'])
    <script src="{{ asset('js/platform/notifications.js') }}"></script>
    <script src="{{ asset('js/platform/admins.js') }}?v={{ file_exists(public_path('js/platform/admins.js')) ? filemtime(public_path('js/platform/admins.js')) : time() }}"></script>
</body>
</html>
