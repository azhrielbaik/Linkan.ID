<!DOCTYPE html>
<html lang="{{ App::getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Log Aktivitas Admin — Platform Admin</title>
    @include('platformadmin.partials.head_assets')
    <link rel="stylesheet" href="{{ asset('css/platform/activity.css') }}">
    <link rel="stylesheet" href="{{ asset('css/platform/autocomplete.css') }}">
</head>
<body>

    {{-- Sidebar --}}
    @include('platformadmin.sidebar.sidebarplatform')

    <div class="platform-main">
        {{-- Header --}}
        <div class="platform-header">
            <div class="platform-header-left">
                <button type="button" class="hamburger-btn" onclick="toggleSidebar()" aria-label="Toggle Sidebar" title="Buka/Tutup Menu"><i class="fas fa-bars"></i></button>
                <h1>{{ __('platform.activity_logs') }}</h1>
            </div>
            <div class="header-right">
                @include('platformadmin.partials.notifications')
                @include('platformadmin.partials.header_profile')
            </div>
        </div>

        <div class="content-wrapper">
            {{-- Stats Grid --}}
            <div class="stats-grid activity-summary-grid">
                <div class="stat-card total">
                    <div class="stat-icon-wrapper"><i class="fas fa-list"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">{{ __('platform.total_activity') }}</div>
                        <div class="stat-val">{{ $totalLogsCount }} Log</div>
                        <div class="stat-sub">{{ __('platform.recorded_in_system') }}</div>
                    </div>
                </div>

                <div class="stat-card users">
                    <div class="stat-icon-wrapper"><i class="fas fa-user-shield"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">Aksi Admin</div>
                        <div class="stat-val">{{ $adminActionCount }} Aksi</div>
                        <div class="stat-sub">Suspend / Verifikasi / Approval</div>
                    </div>
                </div>

                <div class="stat-card products">
                    <div class="stat-icon-wrapper"><i class="fas fa-key"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">Autentikasi User</div>
                        <div class="stat-val">{{ $authActionCount }} Aksi</div>
                        <div class="stat-sub">Login / Daftar / Reset PW</div>
                    </div>
                </div>

                <div class="stat-card payouts">
                    <div class="stat-icon-wrapper"><i class="fas fa-store"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">Aktivitas Seller</div>
                        <div class="stat-val">{{ $sellerActionCount }} Aksi</div>
                        <div class="stat-sub">Produk / Payout / Shortlink</div>
                    </div>
                </div>
            </div>

            {{-- Tabs --}}
            <div class="tabs-container">
                <a href="{{ route('platform-admin.logs.activity', array_merge(request()->except('category', 'page'), ['category' => 'all'])) }}"
                   class="tab-link {{ ($category ?? 'all') === 'all' ? 'active' : '' }}">
                    <i class="fas fa-th-list"></i> <span class="tab-label">{{ __('platform.all_activities') }}</span>
                </a>
                <a href="{{ route('platform-admin.logs.activity', array_merge(request()->except('category', 'page'), ['category' => 'admin'])) }}"
                   class="tab-link {{ ($category ?? '') === 'admin' ? 'active' : '' }}">
                    <i class="fas fa-user-shield"></i> <span class="tab-label">Aksi Admin Platform</span>
                </a>
                <a href="{{ route('platform-admin.logs.activity', array_merge(request()->except('category', 'page'), ['category' => 'auth'])) }}"
                   class="tab-link {{ ($category ?? '') === 'auth' ? 'active' : '' }}">
                    <i class="fas fa-fingerprint"></i> <span class="tab-label">Autentikasi Pengguna</span>
                </a>
                <a href="{{ route('platform-admin.logs.activity', array_merge(request()->except('category', 'page'), ['category' => 'seller'])) }}"
                   class="tab-link {{ ($category ?? '') === 'seller' ? 'active' : '' }}">
                    <i class="fas fa-store"></i> <span class="tab-label">Aktivitas Seller</span>
                </a>
            </div>

            {{-- Pengingat retensi log aktivitas --}}
            @if(isset($expiringLogsCount) && $expiringLogsCount > 0)
                <div class="log-cleanup-banner" style="background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%); border: 1px solid #fde68a; border-radius: 12px; padding: 16px 20px; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; gap: 16px; box-shadow: 0 2px 6px rgba(217, 119, 6, 0.08);">
                    <div style="display: flex; align-items: center; gap: 14px;">
                        <div style="width: 42px; height: 42px; border-radius: 10px; background: #fef08a; color: #b45309; display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0;">
                            <i class="fas fa-history"></i>
                        </div>
                        <div>
                            <div style="font-size: 14px; font-weight: 700; color: #92400e; margin-bottom: 2px;">
                                Pembersihan Log Aktivitas (Retensi 30 Hari)
                            </div>
                            <div style="font-size: 13px; color: #b45309;">
                                Terdapat <strong>{{ number_format($expiringLogsCount, 0, ',', '.') }}</strong> baris log aktivitas berusia &ge; 29 hari. Log berusia lebih dari 30 hari dijadwalkan dihapus setiap hari pukul 02:00 WIB. Anda dapat mencadangkannya sekarang.
                            </div>
                        </div>
                    </div>
                    <div style="display: flex; align-items: center; gap: 10px; flex-shrink: 0;">
                        <a href="{{ route('platform-admin.logs.activity.export-archive') }}" style="display: inline-flex; align-items: center; gap: 8px; background: #d97706; color: #ffffff; padding: 9px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; text-decoration: none; transition: all 0.2s;" onmouseover="this.style.background='#b45309'" onmouseout="this.style.background='#d97706'">
                            <i class="fas fa-download"></i> Unduh Cadangan CSV
                        </a>
                    </div>
                </div>
            @endif

            {{-- Filter & Search Card --}}
            <div class="filter-card">
                <form method="GET" action="{{ route('platform-admin.logs.activity') }}" class="search-form">
                    <input type="hidden" name="category" value="{{ $category }}">

                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" name="search" value="{{ $search ?? '' }}" placeholder="{{ __('platform.search_activity_placeholder') }}" data-autocomplete-type="activity" data-suggest-url="{{ route('platform-admin.logs.activity.suggest') }}" list="autocomplete-activity">
                        <datalist id="autocomplete-activity"></datalist>
                    </div>

                    <select name="action" class="filter-select">
                        <option value="">{{ __('platform.all_action_types') }}</option>
                        <optgroup label="Autentikasi & Akun">
                            <option value="user_login" {{ ($action ?? '') === 'user_login' ? 'selected' : '' }}>User Login</option>
                            <option value="user_logout" {{ ($action ?? '') === 'user_logout' ? 'selected' : '' }}>User Logout</option>
                            <option value="user_register" {{ ($action ?? '') === 'user_register' ? 'selected' : '' }}>User Register (Buat Akun)</option>
                            <option value="password_reset_otp_sent" {{ ($action ?? '') === 'password_reset_otp_sent' ? 'selected' : '' }}>Request OTP Reset Password</option>
                            <option value="password_reset_success" {{ ($action ?? '') === 'password_reset_success' ? 'selected' : '' }}>Reset Password Berhasil</option>
                            <option value="update_account" {{ ($action ?? '') === 'update_account' ? 'selected' : '' }}>Update Pengaturan Akun</option>
                        </optgroup>
                        <optgroup label="Aktivitas Seller">
                            <option value="create_product" {{ ($action ?? '') === 'create_product' ? 'selected' : '' }}>Tambah Produk Digital</option>
                            <option value="update_product" {{ ($action ?? '') === 'update_product' ? 'selected' : '' }}>Update Produk Digital</option>
                            <option value="delete_product" {{ ($action ?? '') === 'delete_product' ? 'selected' : '' }}>Hapus Produk Digital</option>
                            <option value="request_payout" {{ ($action ?? '') === 'request_payout' ? 'selected' : '' }}>Pengajuan Payout / Withdraw</option>
                            <option value="create_shortlink" {{ ($action ?? '') === 'create_shortlink' ? 'selected' : '' }}>Buat Shortlink</option>
                            <option value="update_shortlink" {{ ($action ?? '') === 'update_shortlink' ? 'selected' : '' }}>Update Shortlink</option>
                            <option value="create_support_ticket" {{ ($action ?? '') === 'create_support_ticket' ? 'selected' : '' }}>Buat Tiket Bantuan</option>
                            <option value="reply_support_ticket" {{ ($action ?? '') === 'reply_support_ticket' ? 'selected' : '' }}>Balas Tiket (Seller)</option>
                        </optgroup>
                        <optgroup label="Aksi Admin Platform">
                            <option value="suspend_user" {{ ($action ?? '') === 'suspend_user' ? 'selected' : '' }}>Suspend User</option>
                            <option value="activate_user" {{ ($action ?? '') === 'activate_user' ? 'selected' : '' }}>{{ __('platform.activate') }} User</option>
                            <option value="approve_product" {{ ($action ?? '') === 'approve_product' ? 'selected' : '' }}>Approve Produk</option>
                            <option value="reject_product" {{ ($action ?? '') === 'reject_product' ? 'selected' : '' }}>Reject Produk</option>
                            <option value="approve_payout" {{ ($action ?? '') === 'approve_payout' ? 'selected' : '' }}>Approve Payout</option>
                            <option value="reject_payout" {{ ($action ?? '') === 'reject_payout' ? 'selected' : '' }}>Reject Payout</option>
                            <option value="admin_reply_ticket" {{ ($action ?? '') === 'admin_reply_ticket' ? 'selected' : '' }}>Balas Tiket (Admin)</option>
                            <option value="update_ticket_status" {{ ($action ?? '') === 'update_ticket_status' ? 'selected' : '' }}>Update Status Tiket</option>
                            <option value="update_platform_settings" {{ ($action ?? '') === 'update_platform_settings' ? 'selected' : '' }}>Update Setting Platform</option>
                            <option value="create_broadcast" {{ ($action ?? '') === 'create_broadcast' ? 'selected' : '' }}>Kirim Broadcast</option>
                        </optgroup>
                    </select>

                    <div class="date-picker-box" data-start-name="start_date" data-end-name="end_date" data-start-value="{{ $startDate ?? '' }}" data-end-value="{{ $endDate ?? '' }}" data-placeholder="{{ __('platform.filter_by_date') }}">
                        <i class="fas fa-calendar-alt date-picker-icon"></i>
                        <span class="date-range-display">{{ __('platform.filter_by_date') }}</span>
                        <button type="button" class="date-range-clear-btn" title="Reset Tanggal" style="display: none;"><i class="fas fa-times"></i></button>
                        <input type="hidden" name="start_date" value="{{ $startDate ?? '' }}" class="date-range-hidden-input">
                        <input type="hidden" name="end_date" value="{{ $endDate ?? '' }}" class="date-range-hidden-input">
                    </div>

                    <button type="submit" class="btn-filter"><i class="fas fa-filter"></i> {{ __('platform.filter') }}</button>
                    @if($search || $action || $startDate || $endDate)
                        <a href="{{ route('platform-admin.logs.activity', ['category' => $category]) }}" class="btn-reset">{{ __('platform.reset') }}</a>
                    @endif
                    <a href="{{ route('platform-admin.logs.activity.export-archive') }}" class="btn-backup-log" title="Unduh cadangan data log ke format CSV">
                        <i class="fas fa-file-export"></i> Backup Log
                    </a>
                </form>
            </div>

            {{-- Table Card --}}
            <div class="table-card">
                <div class="table-responsive">
                    <table class="activity-table">
                        <thead>
                            <tr>
                                <th class="col-act-num">#</th>
                                <th class="col-act-time"><i class="fas fa-calendar-alt"></i> {{ __('platform.time') }}</th>
                                <th class="col-act-user"><i class="fas fa-user"></i> Pengguna</th>
                                <th class="col-act-action"><i class="fas fa-bolt"></i> {{ __('platform.action') }}</th>
                                <th class="col-act-desc"><i class="fas fa-info-circle"></i> {{ __('platform.activity_description') }}</th>
                                <th class="col-act-ip"><i class="fas fa-globe"></i> IP Address</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($logs as $index => $log)
                            <tr>
                                <td class="col-act-num">
                                    <span class="table-index-badge">{{ $logs->firstItem() + $index }}</span>
                                </td>
                                <td class="col-act-time">
                                    <span class="act-time-val">{{ $log->created_at->format('d M Y, H:i') }}</span>
                                </td>
                                <td class="col-act-user">
                                    @php
                                        $actorRole = $log->user->role ?? null;
                                        $actorEmail = \App\Models\ActivityLog::maskEmail($log->user->email ?? null);
                                    @endphp
                                    <div class="actor-cell">
                                        @if($actorRole === 'admin_platform')
                                            <span class="user-role-badge role-admin">Admin</span>
                                        @elseif($actorRole === 'admin_seller')
                                            <span class="user-role-badge role-seller">Seller</span>
                                        @else
                                            <span class="user-role-badge role-system">{{ $actorRole ? ucfirst(str_replace('_', ' ', $actorRole)) : 'Sistem' }}</span>
                                        @endif
                                        @if($actorEmail !== '-')
                                            <div class="actor-email">{{ $actorEmail }}</div>
                                        @endif
                                    </div>
                                </td>
                                <td class="col-act-action">
                                    @php
                                        $badgeClass = 'badge-default';
                                        $icon = 'info-circle';
                                        $label = ucwords(str_replace('_', ' ', $log->action));

                                        switch($log->action) {
                                            case 'user_login':
                                                $badgeClass = 'badge-login';
                                                $icon = 'sign-in-alt';
                                                $label = 'User Login';
                                                break;
                                            case 'user_logout':
                                                $badgeClass = 'badge-logout';
                                                $icon = 'sign-out-alt';
                                                $label = 'User Logout';
                                                break;
                                            case 'user_register':
                                                $badgeClass = 'badge-register';
                                                $icon = 'user-plus';
                                                $label = 'Buat Akun';
                                                break;
                                            case 'password_reset_otp_sent':
                                                $badgeClass = 'badge-reset-otp';
                                                $icon = 'key';
                                                $label = 'Request OTP PW';
                                                break;
                                            case 'password_reset_success':
                                                $badgeClass = 'badge-activate';
                                                $icon = 'check-double';
                                                $label = 'Reset PW Sukses';
                                                break;
                                            case 'create_product':
                                                $badgeClass = 'badge-product-create';
                                                $icon = 'box';
                                                $label = 'Tambah Produk';
                                                break;
                                            case 'update_product':
                                                $badgeClass = 'badge-product-update';
                                                $icon = 'edit';
                                                $label = 'Update Produk';
                                                break;
                                            case 'delete_product':
                                                $badgeClass = 'badge-product-delete';
                                                $icon = 'trash-alt';
                                                $label = 'Hapus Produk';
                                                break;
                                            case 'request_payout':
                                                $badgeClass = 'badge-payout-req';
                                                $icon = 'hand-holding-usd';
                                                $label = 'Ajukan Payout';
                                                break;
                                            case 'create_shortlink':
                                                $badgeClass = 'badge-shortlink';
                                                $icon = 'link';
                                                $label = 'Buat Shortlink';
                                                break;
                                            case 'update_shortlink':
                                                $badgeClass = 'badge-shortlink';
                                                $icon = 'link';
                                                $label = 'Update Shortlink';
                                                break;
                                            case 'update_account':
                                                $badgeClass = 'badge-account';
                                                $icon = 'user-cog';
                                                $label = 'Update Profil';
                                                break;
                                            case 'suspend_user':
                                                $badgeClass = 'badge-suspend';
                                                $icon = 'ban';
                                                $label = 'Suspend User';
                                                break;
                                            case 'activate_user':
                                                $badgeClass = 'badge-activate';
                                                $icon = 'check-circle';
                                                $label = 'Aktivasi User';
                                                break;
                                            case 'approve_product':
                                                $badgeClass = 'badge-approve';
                                                $icon = 'check';
                                                $label = 'Approve Produk';
                                                break;
                                            case 'reject_product':
                                                $badgeClass = 'badge-reject';
                                                $icon = 'times';
                                                $label = 'Reject Produk';
                                                break;
                                            case 'approve_payout':
                                                $badgeClass = 'badge-approve';
                                                $icon = 'money-bill-wave';
                                                $label = 'Approve Payout';
                                                break;
                                            case 'reject_payout':
                                                $badgeClass = 'badge-reject';
                                                $icon = 'times-circle';
                                                $label = 'Reject Payout';
                                                break;
                                            case 'create_support_ticket':
                                                $badgeClass = 'badge-reset-otp';
                                                $icon = 'headset';
                                                $label = 'Buat Tiket';
                                                break;
                                            case 'reply_support_ticket':
                                                $badgeClass = 'badge-shortlink';
                                                $icon = 'comment-dots';
                                                $label = 'Balas Tiket';
                                                break;
                                            case 'admin_reply_ticket':
                                                $badgeClass = 'badge-approve';
                                                $icon = 'reply';
                                                $label = 'Balas Tiket';
                                                break;
                                            case 'update_ticket_status':
                                                $badgeClass = 'badge-activate';
                                                $icon = 'tasks';
                                                $label = 'Status Tiket';
                                                break;
                                            case 'update_platform_settings':
                                                $badgeClass = 'badge-default';
                                                $icon = 'cogs';
                                                $label = 'Setting Platform';
                                                break;
                                            case 'create_broadcast':
                                            case 'delete_broadcast':
                                                $badgeClass = 'badge-default';
                                                $icon = 'bullhorn';
                                                $label = 'Broadcast Pesan';
                                                break;
                                        }
                                    @endphp
                                    <span class="badge-action {{ $badgeClass }}">
                                        <i class="fas fa-{{ $icon }}"></i> {{ $label }}
                                    </span>
                                </td>
                                <td class="col-act-desc">
                                    @php $maskedDesc = \App\Models\ActivityLog::maskSensitiveText($log->description); @endphp
                                    <div class="desc-text" title="{{ $maskedDesc }}">{{ Str::limit($maskedDesc, 85) }}</div>
                                </td>
                                <td class="col-act-ip">
                                    <span class="ip-badge" title="{{ $log->user_agent ? __('platform.user_agent_hidden') : '' }}">{{ \App\Models\ActivityLog::maskIp($log->ip_address) }}</span>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="6">
                                    <div class="empty-state">
                                        <i class="fas fa-clipboard"></i>
                                        <p>{{ __('platform.no_activity_logs') }}</p>
                                    </div>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($logs->hasPages())
                    <div class="pagination-container">
                        {{ $logs->links() }}
                    </div>
                @endif
            </div>

        </div>
    </div>

    @vite(['resources/js/app.js'])
    <script src="{{ asset('js/platform/notifications.js') }}"></script>
    <script src="{{ asset('js/platform/search-autocomplete.js') }}"></script>
    <script src="{{ asset('js/platform/activity.js') }}"></script>
</body>
</html>
