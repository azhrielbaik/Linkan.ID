<!DOCTYPE html>
<html lang="{{ App::getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Manajemen Payout — Linkan Platform</title>
    @include('platformadmin.partials.head_assets')
    <link rel="stylesheet" href="{{ asset('css/platform/payouts.css') }}">
</head>
<body>

    @include('platformadmin.sidebar.sidebarplatform')

    <div class="platform-main">
        <div class="platform-header">
            <div class="platform-header-left">
                <button type="button" class="hamburger-btn" onclick="toggleSidebar()" aria-label="Toggle Sidebar" title="Buka/Tutup Menu"><i class="fas fa-bars"></i></button>
                <h1>{{ __('platform.payout_management') }}</h1>
            </div>
            <div class="header-right">
                @include('platformadmin.partials.notifications')
                @include('platformadmin.partials.header_profile')
            </div>
        </div>

        <div class="content-wrapper">
            {{-- Stats Grid --}}
            <div class="stats-grid payout-summary-grid">
                <div class="stat-card pending">
                    <div class="stat-icon-wrapper"><i class="fas fa-clock"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">{{ __('platform.pending_process') }}</div>
                        <div class="stat-val">{{ $totalPendingCount }} Request</div>
                        <div class="stat-sub">Rp {{ number_format($totalPendingAmount, 0, ',', '.') }}</div>
                    </div>
                </div>

                <div class="stat-card approved">
                    <div class="stat-icon-wrapper"><i class="fas fa-check-circle"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">{{ __('platform.payout_approved') }}</div>
                        <div class="stat-val">Rp {{ number_format($totalApprovedAmount, 0, ',', '.') }}</div>
                        <div class="stat-sub">{{ $totalApprovedCount }} Selesai</div>
                    </div>
                </div>

                <div class="stat-card rejected">
                    <div class="stat-icon-wrapper"><i class="fas fa-times-circle"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">{{ __('platform.payout_rejected') }}</div>
                        <div class="stat-val">{{ $totalRejectedCount }} Request</div>
                        <div class="stat-sub">{{ $totalOnHoldCount ?? 0 }} Ditahan • {{ $totalCancelledCount ?? 0 }} Dibatalkan</div>
                    </div>
                </div>

                <div class="stat-card commission">
                    <div class="stat-icon-wrapper"><i class="fas fa-coins"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">{{ __('platform.total_commission') }} ({{ $commissionPercent }}%)</div>
                        <div class="stat-val">Rp {{ number_format($totalCommissionEarned, 0, ',', '.') }}</div>
                        <div class="stat-sub">{{ __('platform.platform_earnings_chart') }}</div>
                    </div>
                </div>
            </div>

            {{-- Workflow Tabs --}}
            <div class="tabs-container">
                <a href="{{ route('platform-admin.payouts.index', array_merge(request()->except('tab', 'page'), ['tab' => 'all'])) }}"
                   class="tab-link {{ ($tab ?? 'all') === 'all' ? 'active' : '' }}">
                    <i class="fas fa-money-bill-wave"></i> <span class="tab-label">{{ __('platform.all_requests') }}</span>
                </a>
                <a href="{{ route('platform-admin.payouts.index', array_merge(request()->except('tab', 'page'), ['tab' => 'pending'])) }}"
                   class="tab-link {{ ($tab ?? '') === 'pending' ? 'active' : '' }}">
                    <i class="fas fa-hourglass-half"></i> <span class="tab-label">Menunggu</span>
                    @if($totalPendingCount > 0)
                        <span class="tab-counter">{{ $totalPendingCount }}</span>
                    @endif
                </a>
                <a href="{{ route('platform-admin.payouts.index', array_merge(request()->except('tab', 'page'), ['tab' => 'processing'])) }}"
                   class="tab-link {{ ($tab ?? '') === 'processing' ? 'active' : '' }}">
                    <i class="fas fa-spinner"></i> <span class="tab-label">Diproses</span>
                    @if(($totalProcessingCount ?? 0) > 0)
                        <span class="tab-counter">{{ $totalProcessingCount }}</span>
                    @endif
                </a>
                <a href="{{ route('platform-admin.payouts.index', array_merge(request()->except('tab', 'page'), ['tab' => 'on_hold'])) }}"
                   class="tab-link {{ ($tab ?? '') === 'on_hold' ? 'active' : '' }}">
                    <i class="fas fa-pause-circle"></i> <span class="tab-label">Ditahan</span>
                    @if(($totalOnHoldCount ?? 0) > 0)
                        <span class="tab-counter">{{ $totalOnHoldCount }}</span>
                    @endif
                </a>
                <a href="{{ route('platform-admin.payouts.index', array_merge(request()->except('tab', 'page'), ['tab' => 'completed'])) }}"
                   class="tab-link {{ in_array(($tab ?? ''), ['completed', 'approved'], true) ? 'active' : '' }}">
                    <i class="fas fa-check-circle"></i> <span class="tab-label">Selesai</span>
                </a>
                <a href="{{ route('platform-admin.payouts.index', array_merge(request()->except('tab', 'page'), ['tab' => 'rejected'])) }}"
                   class="tab-link {{ ($tab ?? '') === 'rejected' ? 'active' : '' }}">
                    <i class="fas fa-times-circle"></i> <span class="tab-label">{{ __('platform.rejected_status') }}</span>
                </a>
                <a href="{{ route('platform-admin.payouts.index', array_merge(request()->except('tab', 'page'), ['tab' => 'cancelled'])) }}"
                   class="tab-link {{ ($tab ?? '') === 'cancelled' ? 'active' : '' }}">
                    <i class="fas fa-ban"></i> <span class="tab-label">Dibatalkan</span>
                </a>
            </div>

            {{-- Filter & Search Card --}}
            <div class="filter-card">
                <form method="GET" action="{{ route('platform-admin.payouts.index') }}" class="search-form">
                    <input type="hidden" name="tab" value="{{ $tab }}">

                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" name="search" value="{{ $search ?? '' }}" placeholder="{{ __('platform.search_payout_placeholder') }}" data-autocomplete-type="payouts" list="autocomplete-payouts">
                        <datalist id="autocomplete-payouts"></datalist>
                    </div>

                    <select name="method" class="filter-select">
                        <option value="">{{ __('platform.all_methods') }}</option>
                        <option value="Bank" {{ ($method ?? '') === 'Bank' ? 'selected' : '' }}>Bank Transfer</option>
                        <option value="DANA" {{ ($method ?? '') === 'DANA' ? 'selected' : '' }}>DANA</option>
                        <option value="ShopeePay" {{ ($method ?? '') === 'ShopeePay' ? 'selected' : '' }}>ShopeePay</option>
                    </select>

                    <div class="date-picker-box" data-start-name="start_date" data-end-name="end_date" data-start-value="{{ $startDate ?? '' }}" data-end-value="{{ $endDate ?? '' }}" data-placeholder="{{ __('platform.filter_by_date') }}">
                        <i class="fas fa-calendar-alt date-picker-icon"></i>
                        <span class="date-range-display">{{ __('platform.filter_by_date') }}</span>
                        <button type="button" class="date-range-clear-btn" title="Reset Tanggal" style="display: none;"><i class="fas fa-times"></i></button>
                        <input type="hidden" name="start_date" value="{{ $startDate ?? '' }}" class="date-range-hidden-input">
                        <input type="hidden" name="end_date" value="{{ $endDate ?? '' }}" class="date-range-hidden-input">
                    </div>

                    <button type="submit" class="btn-filter"><i class="fas fa-filter"></i> {{ __('platform.filter') }}</button>
                    @if($search || $method || $startDate || $endDate)
                        <a href="{{ route('platform-admin.payouts.index', ['tab' => $tab]) }}" class="btn-reset">{{ __('platform.reset') }}</a>
                    @endif
                    <a href="{{ route('platform-admin.payouts.export', request()->only(['tab', 'search', 'method', 'start_date', 'end_date'])) }}" class="btn-filter" style="background: #059669; text-decoration: none; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fas fa-file-csv"></i> Export CSV
                    </a>
                </form>
            </div>

            {{-- Table Card --}}
            <div class="table-card">
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th style="width: 52px; text-align: center;">#</th>
                                <th><i class="fas fa-user"></i> {{ __('platform.seller') }}</th>
                                <th><i class="fas fa-wallet"></i> {{ __('platform.account_details') }}</th>
                                <th><i class="fas fa-money-bill-wave"></i> {{ __('platform.net_amount') }}</th>
                                <th><i class="fas fa-calendar-alt"></i> {{ __('platform.request_date') }}</th>
                                <th><i class="fas fa-chart-line"></i> {{ __('platform.status') }}</th>
                                <th style="text-align: center;"><i class="fas fa-cog"></i> {{ __('platform.action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($payouts as $index => $payout)
                            <tr>
                                <td style="text-align: center;">
                                    <span class="table-index-badge">{{ $payouts->firstItem() + $index }}</span>
                                </td>
                                <td>
                                    <div class="seller-name">{{ $payout->user->name ?? '-' }}</div>
                                    <div class="seller-email">{{ $payout->user->email ?? '-' }}</div>
                                    <div style="font-size: 11px; color: #64748b; font-weight: 600;">{{ $payout->payout_code ?? ('#'.$payout->id) }}</div>
                                    @if(!empty($riskBadgesByPayout[$payout->id] ?? []))
                                        <div style="display: flex; flex-wrap: wrap; gap: 4px; margin-top: 4px;">
                                            @foreach($riskBadgesByPayout[$payout->id] as $badge)
                                                @php
                                                    $badgeStyle = $badge['tone'] === 'danger'
                                                        ? 'background: #fee2e2; color: #991b1b; border: 1px solid #fecaca;'
                                                        : 'background: #fef3c7; color: #92400e; border: 1px solid #fde68a;';
                                                @endphp
                                                <span style="display: inline-block; padding: 1px 6px; border-radius: 9999px; font-size: 10px; font-weight: 700; {{ $badgeStyle }}">{{ $badge['label'] }}</span>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    @php
                                        $methodClass = 'method-' . strtolower($payout->method);
                                        $icon = $payout->method === 'Bank' ? 'university' : 'wallet';
                                    @endphp
                                    <div class="method-row">
                                        <span class="method-tag {{ $methodClass }}">
                                            <i class="fas fa-{{ $icon }}"></i> {{ $payout->method }}{{ $payout->bank_name ? ' (' . $payout->bank_name . ')' : '' }}
                                        </span>
                                        <span class="account-num-val">{{ $payout->account_number ?? '-' }}</span>
                                    </div>
                                    <div class="account-name-val">a.n {{ $payout->account_name ?? '-' }}</div>
                                </td>
                                <td style="white-space: nowrap;">
                                    <div class="amount-net">Rp {{ number_format($payout->amount, 0, ',', '.') }}</div>
                                    @if(($payout->commission ?? 0) > 0)
                                        <div class="amount-breakdown">
                                            {{ __('platform.fee') }}: Rp {{ number_format($payout->commission, 0, ',', '.') }}
                                        </div>
                                    @endif
                                </td>
                                <td style="white-space: nowrap; color: #64748b; font-size: 12.5px;">
                                    {{ $payout->created_at->format('d M Y, H:i') }}
                                </td>
                                <td>
                                    @if(in_array($payout->status, ['approved', 'completed'], true))
                                        <span class="badge badge-approved">
                                            <i class="fas fa-check-circle"></i> Selesai
                                        </span>
                                    @elseif($payout->status === 'processing')
                                        <span class="badge" style="background: #dbeafe; color: #1d4ed8;">
                                            <i class="fas fa-spinner"></i> Diproses
                                        </span>
                                    @elseif($payout->status === 'on_hold')
                                        <span class="badge" style="background: #ffedd5; color: #c2410c;">
                                            <i class="fas fa-pause-circle"></i> Ditahan
                                        </span>
                                    @elseif($payout->status === 'cancelled')
                                        <span class="badge" style="background: #f1f5f9; color: #475569;">
                                            <i class="fas fa-ban"></i> Dibatalkan
                                        </span>
                                    @elseif($payout->status === 'rejected')
                                        <span class="badge badge-rejected">
                                            <i class="fas fa-times-circle"></i> {{ __('platform.rejected_status') }}
                                        </span>
                                    @else
                                        <span class="badge badge-pending">
                                            <i class="fas fa-clock"></i> {{ __('platform.pending_status') }}
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <div class="action-btns" style="flex-wrap: wrap;">
                                        <button type="button" class="btn-act btn-detail" onclick="showDetailModal({{ $payout->id }})">
                                            <i class="fas fa-eye"></i> Detail
                                        </button>

                                        @if(in_array($payout->status, ['pending', 'on_hold'], true))
                                            <form method="POST" action="{{ route('platform-admin.payouts.process', $payout->id) }}" style="display: inline;">
                                                @csrf
                                                <button type="submit" class="btn-act" style="background: #2563eb; color: #fff;">
                                                    <i class="fas fa-play"></i> Proses
                                                </button>
                                            </form>
                                        @endif

                                        @if($payout->status === 'processing')
                                            <button type="button" class="btn-act btn-approve" onclick="showCompleteModal({{ $payout->id }}, '{{ addslashes($payout->user->name ?? 'Seller') }}', 'Rp {{ number_format($payout->amount, 0, ',', '.') }}', '{{ addslashes($payout->bank_name ?? strtoupper($payout->method)) }}', '{{ addslashes($payout->account_number ?? '-') }}', '{{ addslashes($payout->account_name ?? '-') }}')">
                                                <i class="fas fa-check-double"></i> Selesai
                                            </button>
                                        @endif

                                        @if(in_array($payout->status, ['pending', 'processing'], true))
                                            <button type="button" class="btn-act" style="background: #ea580c; color: #fff;" onclick="showHoldModal({{ $payout->id }}, '{{ addslashes($payout->user->name ?? 'Seller') }}', 'Rp {{ number_format($payout->amount, 0, ',', '.') }}')">
                                                <i class="fas fa-pause"></i> Tahan
                                            </button>
                                        @endif

                                        @if(in_array($payout->status, ['pending', 'processing', 'on_hold'], true))
                                            <button type="button" class="btn-act btn-reject" onclick="showRejectModal({{ $payout->id }}, '{{ addslashes($payout->user->name ?? 'Seller') }}', 'Rp {{ number_format($payout->amount, 0, ',', '.') }}')">
                                                <i class="fas fa-times"></i> {{ __('platform.reject') }}
                                            </button>
                                        @endif

                                        @if(!empty($payout->transfer_proof))
                                            <a href="{{ route('platform-admin.payouts.proof', $payout->id) }}" class="btn-act btn-approve" style="text-decoration: none;">
                                                <i class="fas fa-download"></i> Bukti
                                            </a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <i class="fas fa-inbox"></i>
                                        <p>{{ __('platform.no_payouts_found') }}</p>
                                    </div>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($payouts->hasPages())
                    <div class="pagination-container">
                        {{ $payouts->links('platformadmin.partials.pagination') }}
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Modal Complete Payout (Bukti Transfer + Referensi + Password Admin) -->
    <div id="completePayoutModal" class="modal">
        <div class="modal-card">
            <div class="modal-header">
                <h3><i class="fas fa-check-double" style="color: #10b981; margin-right: 6px;"></i>Selesaikan Transfer Payout</h3>
                <button type="button" class="modal-close" onclick="closeCompleteModal()">&times;</button>
            </div>
            <form id="completePayoutForm" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="modal-body">
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px 16px; margin-bottom: 16px; font-size: 13px;">
                        <div><strong>Seller:</strong> <span id="completeModalSellerName">-</span></div>
                        <div><strong>Nominal Net:</strong> <span id="completeModalPayoutAmount" style="font-weight: 800; color: #059669;">-</span></div>
                        <div><strong>Tujuan:</strong> <span id="completeModalDestination">-</span></div>
                    </div>

                    <div class="form-group-custom">
                        <label for="complete_reference_number">No. Referensi Transfer Bank <span style="color: #ef4444;">*</span></label>
                        <input type="text" id="complete_reference_number" name="reference_number" class="form-control-custom" required placeholder="Contoh: TRF-20261228-99812">
                    </div>

                    <div class="form-group-custom">
                        <label for="complete_transfer_proof">Bukti Transfer (JPG, PNG, PDF maks. 5 MB) <span style="color: #ef4444;">*</span></label>
                        <input type="file" id="complete_transfer_proof" name="transfer_proof" class="form-control-custom" accept=".jpg,.jpeg,.png,.pdf" required>
                    </div>

                    <div class="form-group-custom">
                        <label for="complete_admin_notes">Catatan ke Seller (Opsional)</label>
                        <textarea id="complete_admin_notes" name="admin_notes" class="form-control-custom" rows="2" placeholder="Informasi tambahan untuk seller..."></textarea>
                    </div>

                    <div class="form-group-custom" style="margin-bottom: 0;">
                        <label for="complete_admin_password">{{ __('platform.admin_password_label') }} <span style="color: #ef4444;">*</span></label>
                        <input type="password" id="complete_admin_password" name="admin_password" class="form-control-custom" required placeholder="{{ __('platform.admin_password_placeholder') }}">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-modal-cancel" onclick="closeCompleteModal()">{{ __('platform.cancel') }}</button>
                    <button type="submit" class="btn-modal-submit" style="background: #10b981;"><i class="fas fa-check-double"></i> Konfirmasi Selesai</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Hold Payout -->
    <div id="holdPayoutModal" class="modal">
        <div class="modal-card">
            <div class="modal-header">
                <h3><i class="fas fa-pause-circle" style="color: #ea580c; margin-right: 6px;"></i>Tahan Sementara Payout</h3>
                <button type="button" class="modal-close" onclick="closeHoldModal()">&times;</button>
            </div>
            <form id="holdPayoutForm" method="POST">
                @csrf
                <div class="modal-body">
                    <div style="margin-bottom: 14px; font-size: 14px;">
                        <div><strong>Seller:</strong> <span id="holdModalSellerName">-</span></div>
                        <div><strong>Nominal:</strong> <span id="holdModalPayoutAmount">-</span></div>
                    </div>
                    <div class="form-group-custom" style="margin-bottom: 0;">
                        <label for="hold_admin_notes">Alasan / Catatan Penahanan <span style="color: #ef4444;">*</span></label>
                        <textarea id="hold_admin_notes" name="admin_notes" class="form-control-custom" rows="4" required placeholder="Contoh: Menunggu penyelesaian sengketa pesanan aktif..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-modal-cancel" onclick="closeHoldModal()">{{ __('platform.cancel') }}</button>
                    <button type="submit" class="btn-modal-submit" style="background: #ea580c;"><i class="fas fa-pause"></i> Tahan Payout</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Approve Payout (Legacy) -->
    <div id="approvePayoutModal" class="modal">
        <div class="modal-card">
            <div class="modal-header">
                <h3><i class="fas fa-shield-alt" style="color: #10b981; margin-right: 6px;"></i>{{ __('platform.confirm_payout_password_title') }}</h3>
                <button type="button" class="modal-close" onclick="closeApproveModal()">&times;</button>
            </div>
            <form id="approvePayoutForm" method="POST">
                @csrf
                <div class="modal-body">
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px 16px; margin-bottom: 18px; font-size: 13px;">
                        <div><strong>{{ __('platform.seller') }}:</strong> <span id="approveModalSellerName">-</span></div>
                        <div><strong>{{ __('platform.amount') }}:</strong> <span id="approveModalPayoutAmount">-</span></div>
                        <div><strong>Tujuan Transfer:</strong> <span id="approveModalDestination">-</span></div>
                    </div>
                    <div class="form-group-custom" style="margin-bottom: 0;">
                        <label for="approve_admin_password">{{ __('platform.admin_password_label') }} <span style="color: #ef4444;">*</span></label>
                        <input type="password" id="approve_admin_password" name="admin_password" class="form-control-custom" placeholder="{{ __('platform.admin_password_placeholder') }}" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-modal-cancel" onclick="closeApproveModal()">{{ __('platform.cancel') }}</button>
                    <button type="submit" class="btn-modal-submit" style="background: #10b981;"><i class="fas fa-check"></i> {{ __('platform.approve') }}</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Reject Payout -->
    <div id="rejectPayoutModal" class="modal">
        <div class="modal-card">
            <div class="modal-header">
                <h3><i class="fas fa-times-circle" style="color: #ef4444; margin-right: 6px;"></i>{{ __('platform.reject_withdraw_title') }}</h3>
                <button type="button" class="modal-close" onclick="closeRejectModal()">&times;</button>
            </div>
            <form id="rejectPayoutForm" method="POST">
                @csrf
                <div class="modal-body">
                    <div style="background: #fef2f2; border: 1px solid #fee2e2; border-radius: 10px; padding: 12px 16px; margin-bottom: 16px; font-size: 13px; color: #991b1b;">
                        <i class="fas fa-info-circle"></i> {{ __('platform.reject_withdraw_warning') }}
                    </div>
                    <div style="margin-bottom: 14px; font-size: 14px;">
                        <div><strong>{{ __('platform.seller') }}:</strong> <span id="modalSellerName">-</span></div>
                        <div><strong>{{ __('platform.amount') }}:</strong> <span id="modalPayoutAmount">-</span></div>
                    </div>
                    <div class="form-group-custom">
                        <label>{{ __('platform.rejection_reason') }} <span style="color: #ef4444;">*</span></label>
                        <textarea name="rejection_reason" class="form-control-custom" rows="4" required placeholder="{{ __('platform.enter_rejection_reason') }}"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-modal-cancel" onclick="closeRejectModal()">{{ __('platform.cancel') }}</button>
                    <button type="submit" class="btn-modal-submit"><i class="fas fa-times"></i> {{ __('platform.reject_and_refund') }}</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Detail & Timeline Payout -->
    <div id="payoutDetailModal" class="modal">
        <div class="modal-card" style="max-width: 600px;">
            <div class="modal-header">
                <h3><i class="fas fa-list-ul" style="color: #ED842C; margin-right: 6px;"></i>Detail &amp; Timeline <span id="detailPayoutCode">-</span></h3>
                <button type="button" class="modal-close" onclick="closeDetailModal()">&times;</button>
            </div>
            <div class="modal-body">
                <div id="detailSummaryBox" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; margin-bottom: 14px; font-size: 13px; line-height: 1.7;"></div>
                <div id="detailRiskBox" style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 10px; padding: 12px 14px; margin-bottom: 14px; font-size: 12.5px; line-height: 1.7;"></div>
                <div id="detailProofContainer" style="margin-bottom: 14px;"></div>
                <h4 style="margin: 0 0 10px 0; font-size: 14px; color: #0f172a;">Riwayat Status</h4>
                <div id="detailTimelineContainer" style="display: flex; flex-direction: column; gap: 10px; border-left: 2px solid #e2e8f0; padding-left: 14px; font-size: 13px;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-modal-cancel" onclick="closeDetailModal()">{{ __('platform.close') }}</button>
            </div>
        </div>
    </div>

    <!-- Modal Detail Alasan Penolakan (Legacy) -->
    <div id="reasonDetailModal" class="modal">
        <div class="modal-card">
            <div class="modal-header">
                <h3><i class="fas fa-info-circle" style="color: #ED842C; margin-right: 6px;"></i>{{ __('platform.rejection_notes') }}</h3>
                <button type="button" class="modal-close" onclick="closeReasonModal()">&times;</button>
            </div>
            <div class="modal-body">
                <div style="margin-bottom: 12px; font-size: 12px; color: #94a3b8;">
                    {{ __('platform.processed_at') }}: <span id="reasonProcessedAt" style="color: #1e293b; font-weight: 600;">-</span>
                </div>
                <div class="form-group-custom">
                    <label>{{ __('platform.rejection_reason') }}:</label>
                    <div id="reasonContent" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; font-size: 14px; line-height: 1.6; white-space: pre-wrap;"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-modal-cancel" onclick="closeReasonModal()">{{ __('platform.close') }}</button>
            </div>
        </div>
    </div>

    <script>
        window.PlatformPayoutsConfig = {
            payoutsBaseUrl: '{{ route('platform-admin.payouts.index') }}',
            approveText: '{{ __('platform.approve') }}'
        };
    </script>
    @vite(['resources/js/app.js'])
    <script src="{{ asset('js/platform/notifications.js') }}"></script>
    <script src="{{ asset('js/platform/payouts.js') }}?v={{ filemtime(public_path('js/platform/payouts.js')) }}"></script>
</body>
</html>
