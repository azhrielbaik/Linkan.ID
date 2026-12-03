<!DOCTYPE html>
<html lang="{{ App::getLocale() }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('platform.dashboard') }} — Platform Admin</title>
    @include('platformadmin.partials.head_assets')
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
    <link rel="stylesheet" href="{{ asset('css/platform/berandaplatform.css') }}">
</head>
<body>

    {{-- Sidebar --}}
    @include('platformadmin.sidebar.sidebarplatform')

    <div class="platform-main">
        {{-- Header Bar --}}
        <div class="platform-header">
            <div class="platform-header-left">
                <button type="button" class="hamburger-btn" onclick="toggleSidebar()" aria-label="Toggle Sidebar" title="Buka/Tutup Menu"><i class="fas fa-bars"></i></button>
                <h1>{{ __('platform.dashboard') }}</h1>
            </div>
            <div class="header-right">
                @include('platformadmin.partials.notifications')
                @include('platformadmin.partials.header_profile')
            </div>
        </div>

        <div class="content-wrapper">

            <section class="work-queue" aria-labelledby="work-queue-title">
                <h2 class="toolbar-title" id="work-queue-title">{{ __('platform.work_queue_title') }}</h2>
                <div class="work-queue-grid">
                    <a class="work-queue-card" href="{{ route('platform-admin.verifikasi', ['status' => 'pending']) }}">
                        <i class="fas fa-box-open" aria-hidden="true"></i>
                        <strong>{{ number_format($workQueue['products'], 0, ',', '.') }}</strong>
                        <span>{{ __('platform.work_queue_products') }}</span>
                    </a>
                    <a class="work-queue-card" href="{{ route('platform-admin.payouts.index', ['tab' => 'pending']) }}">
                        <i class="fas fa-wallet" aria-hidden="true"></i>
                        <strong>{{ number_format($workQueue['payouts'], 0, ',', '.') }}</strong>
                        <span>{{ __('platform.work_queue_payouts') }}</span>
                    </a>
                    <a class="work-queue-card" href="{{ route('platform-admin.tickets.index', ['status' => 'awaiting_admin_reply']) }}">
                        <i class="fas fa-comments" aria-hidden="true"></i>
                        <strong>{{ number_format($workQueue['tickets'], 0, ',', '.') }}</strong>
                        <span>{{ __('platform.work_queue_tickets') }}</span>
                    </a>
                    <a class="work-queue-card" href="{{ route('platform-admin.disputes.index', ['status' => 'awaiting_decision']) }}">
                        <i class="fas fa-scale-balanced" aria-hidden="true"></i>
                        <strong>{{ number_format($workQueue['disputes'], 0, ',', '.') }}</strong>
                        <span>{{ __('platform.work_queue_disputes') }}</span>
                    </a>
                </div>
            </section>

            {{-- Toolbar Export --}}
            <div class="dashboard-toolbar">
                <div class="toolbar-title">{{ __('platform.platform_earnings_chart') }}</div>
                <div class="export-actions">
                    <a href="{{ route('platform-admin.export.excel') }}" class="btn-export">
                        <i class="fas fa-file-excel" style="color: #16a34a;"></i> {{ __('platform.export_excel') }}
                    </a>
                    <button class="btn-export btn-primary" onclick="printCommissionReport()">
                        <i class="fas fa-print"></i> {{ __('platform.export_pdf') }}
                    </button>
                </div>
            </div>

            {{-- 2. Grafik Pendapatan Platform (Harian) --}}
            <div class="chart-card">
                <div class="chart-header">
                    <div>
                        <div class="chart-header-sub">TREND KOMISI HARIAN</div>
                        <h3>Total Komisi Masuk (Harian)</h3>
                    </div>
                    <div class="chart-period-tabs">
                        <button type="button" class="chart-tab-btn active" id="btnDaily7" onclick="switchChartPeriod('7days')">
                            7 Hari Terakhir
                        </button>
                        <button type="button" class="chart-tab-btn" id="btnDaily30" onclick="switchChartPeriod('30days')">
                            30 Hari Terakhir
                        </button>
                    </div>
                </div>
                <div class="chart-canvas-wrapper">
                    <div id="komisi-chart"></div>
                </div>
            </div>

            {{-- 3 & 4. Top Seller & Riwayat Komisi Terkini --}}
            <div class="two-col-grid">
                
                {{-- Top Seller Ranking --}}
                <div class="section-card">
                    <div class="section-card-header">
                        <h3><i class="fas fa-trophy" style="color: #ED842C; margin-right: 6px;"></i>{{ __('platform.top_sellers') }}</h3>
                        <span class="section-card-subtitle">Top 5 Seller</span>
                    </div>
                    <ul class="seller-list">
                        @forelse($topSellers as $idx => $seller)
                        <li class="seller-list-item">
                            <div class="seller-left-info">
                                @php
                                    $rankClass = 'rank-other';
                                    if ($idx === 0) $rankClass = 'rank-1';
                                    elseif ($idx === 1) $rankClass = 'rank-2';
                                    elseif ($idx === 2) $rankClass = 'rank-3';
                                @endphp
                                <div class="rank-badge {{ $rankClass }}">
                                    {{ $idx + 1 }}
                                </div>
                                <div class="seller-avatar-small">
                                    {{ strtoupper(substr($seller->name, 0, 2)) }}
                                </div>
                                <div class="seller-text">
                                    <div class="name">{{ $seller->name }}</div>
                                    <div class="sub">{{ $seller->total_products }} Produk &bull; {{ $seller->total_sales_count }} Penjualan</div>
                                </div>
                            </div>
                            <div class="seller-stats-right">
                                <div class="seller-commission-earned">Rp {{ number_format($seller->total_commission_earned, 0, ',', '.') }}</div>
                                <div class="seller-sales-count">Komisi Platform</div>
                            </div>
                        </li>
                        @empty
                        <li class="empty-state">
                            <i class="fas fa-trophy"></i>
                            <p>{{ __('platform.no_top_sellers') }}</p>
                        </li>
                        @endforelse
                    </ul>
                </div>

                {{-- Riwayat Komisi Terkini --}}
                <div class="section-card">
                    <div class="section-card-header">
                        <h3><i class="fas fa-history" style="color: #ED842C; margin-right: 6px;"></i>{{ __('platform.recent_commissions') }}</h3>
                        <span class="section-card-subtitle">Live Feed</span>
                    </div>
                    <ul class="commission-list" id="commissionList">
                        @forelse($commissions->take(5) as $c)
                        <li class="commission-list-item">
                            <div class="commission-left-info">
                                <div class="commission-avatar-small">
                                    {{ strtoupper(substr($c->seller_name ?? 'S', 0, 2)) }}
                                </div>
                                <div class="commission-text">
                                    <div class="name">{{ $c->seller_name }}</div>
                                    <div class="sub">{{ \Carbon\Carbon::parse($c->created_at)->translatedFormat('d M Y • H:i') }}</div>
                                </div>
                            </div>
                            <div class="commission-stats-right">
                                <div class="commission-amount-badge">+Rp {{ number_format($c->commission, 0, ',', '.') }}</div>
                                <div class="commission-sub-label">Komisi Platform</div>
                            </div>
                        </li>
                        @empty
                        <li class="empty-state">
                            <i class="fas fa-inbox"></i>
                            <p>{{ __('platform.no_commission_data') }}</p>
                        </li>
                        @endforelse
                    </ul>
                </div>

            </div>

        </div>
    </div>

    <script>
        window.PlatformDashboardData = {
            daily7Labels: @json($daily7Labels),
            daily7Data: @json($daily7Data),
            daily30Labels: @json($daily30Labels),
            daily30Data: @json($daily30Data),
            commissionsUrl: '{{ route('platform-admin.commissions') }}',
            printUrl: '{{ route("platform-admin.print") }}',
            csrfToken: '{{ csrf_token() }}'
        };
    </script>
    @vite(['resources/js/app.js'])
    <script src="{{ asset('js/platform/notifications.js') }}"></script>
    <script src="{{ asset('js/platform/berandaplatform.js') }}"></script>
    <script src="{{ asset('js/platform/activity.js') }}"></script>
</body>
</html>
