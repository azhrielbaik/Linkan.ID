<!DOCTYPE html>
<html lang="{{ App::getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Admin — Platform Admin</title>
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
                <h1>Manajemen Admin</h1>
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

            <div class="setting-card admin-create-card">
                <div class="setting-card-header">
                    <div class="setting-card-icon">
                        <i class="fas fa-user-shield"></i>
                    </div>
                    <div class="setting-card-title-wrap">
                        <h2>Tambah Admin Platform</h2>
                        <p>Buat akun admin dan tetapkan jobdesk sesuai kebutuhan operasional.</p>
                    </div>
                </div>
                <form id="createAdminForm" action="{{ route('platform-admin.admins.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="admin_password" id="create_admin_password">
                    <div class="admin-form-grid">
                        <div class="form-group">
                            <label for="admin_name">Nama</label>
                            <input type="text" id="admin_name" name="name" value="{{ old('name') }}" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label for="admin_email">Email</label>
                            <input type="email" id="admin_email" name="email" value="{{ old('email') }}" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label for="admin_password">Password Akun</label>
                            <input type="password" id="admin_password" name="password" class="form-control" minlength="8" required>
                        </div>
                        <div class="form-group">
                            <label for="admin_role">Role</label>
                            <select id="admin_role" name="role" class="form-control" required>
                                @foreach($roles as $role)
                                    <option value="{{ $role->name }}" @selected(old('role') === $role->name)>
                                        {{ $role->label }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="admin-form-actions">
                        <button type="button" class="btn-filter" onclick="openAdminVerificationModal(document.getElementById('createAdminForm'), 'menambahkan admin baru')">
                            <i class="fas fa-plus"></i> Tambah Admin
                        </button>
                    </div>
                </form>
            </div>

            <div class="table-card admin-table-card">
                <div class="table-card-header">
                    <h2><i class="fas fa-users-cog"></i> Daftar Admin Platform</h2>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Nama</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($admins as $admin)
                                <tr>
                                    <td>{{ $admin->name }}</td>
                                    <td>{{ $admin->email }}</td>
                                    <td>
                                        @if($admin->role === 'admin_platform')
                                            <span class="admin-role-badge">
                                                <i class="fas fa-crown"></i> Super Admin
                                            </span>
                                        @else
                                            <form action="{{ route('platform-admin.admins.role.update', $admin->id) }}" method="POST" class="admin-role-update" onsubmit="return false;">
                                                @csrf
                                                <input type="hidden" name="admin_password" class="admin-password-hidden">
                                                <select name="role" class="form-control">
                                                    @foreach($roles as $role)
                                                        <option value="{{ $role->name }}" @selected($admin->role === $role->name)>
                                                            {{ $role->label }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                <button type="button" class="btn-filter" onclick="openAdminVerificationModal(this.form, 'mengubah role admin {{ addslashes($admin->name) }}')">
                                                    Simpan
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                    <td>
                                        @if($admin->role === 'admin_platform')
                                            -
                                        @else
                                            <span class="admin-action-hint">Role dapat diperbarui</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="admin-empty-state">Belum ada akun admin platform.</td>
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
