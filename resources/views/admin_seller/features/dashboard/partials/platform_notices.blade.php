@php
    $noticesList = $platformNotices ?? [];
    $noticesCount = count($noticesList);
@endphp

<section class="platform-notices-section" aria-labelledby="platformNoticesHeading">
    <div class="section-header platform-notices-header">
        <div class="platform-notices-heading-group">
            <h3 id="platformNoticesHeading">Pemberitahuan Admin Platform</h3>
            @if($noticesCount > 0)
                <span class="platform-notices-count">{{ $noticesCount }}</span>
            @endif
        </div>
    </div>

    @if($noticesCount === 0)
        <div class="platform-notices-empty">
            <i class="fas fa-circle-check" aria-hidden="true"></i>
            <p class="platform-notices-empty-title">Semua dalam kondisi aman</p>
            <p class="platform-notices-empty-desc">Belum ada pengumuman, peringatan, atau penahanan dana dari Admin Platform.</p>
        </div>
    @else
        <div class="platform-notices-grid">
            @foreach($noticesList as $notice)
                <button type="button"
                        class="platform-notice-card is-{{ $notice['severity'] }}"
                        data-notice-card="1"
                        data-notice-payload='@json($notice)'>
                    <div class="platform-notice-top">
                        <span class="platform-notice-icon is-{{ $notice['severity'] }}" aria-hidden="true">
                            <i class="{{ $notice['icon'] }}"></i>
                        </span>
                        <span class="platform-notice-badge is-{{ $notice['severity'] }}">
                            {{ $notice['category'] }}
                        </span>
                    </div>

                    <h4 class="platform-notice-title">{{ $notice['title'] }}</h4>
                    <p class="platform-notice-summary">{{ $notice['summary'] }}</p>

                    <div class="platform-notice-footer">
                        <span class="platform-notice-time">
                            <i class="far fa-clock" aria-hidden="true"></i> {{ $notice['time_ago'] }}
                        </span>
                        <span class="platform-notice-cta">
                            Selengkapnya <i class="fas fa-chevron-right" aria-hidden="true"></i>
                        </span>
                    </div>
                </button>
            @endforeach
        </div>
    @endif
</section>

<dialog id="platformNoticeModal" class="platform-notice-dialog" aria-labelledby="platformNoticeModalTitle">
    <div class="platform-notice-dialog-inner">
        <div class="platform-notice-dialog-header">
            <div class="platform-notice-dialog-heading">
                <span id="platformNoticeModalIcon" class="platform-notice-icon is-info" aria-hidden="true">
                    <i class="fas fa-circle-info"></i>
                </span>
                <div>
                    <span id="platformNoticeModalBadge" class="platform-notice-badge is-info">Pengumuman</span>
                    <h3 id="platformNoticeModalTitle" class="platform-notice-dialog-title">Detail Pemberitahuan</h3>
                </div>
            </div>
            <button type="button" class="platform-notice-dialog-close" data-close-notice-modal="1" aria-label="Tutup">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
        </div>

        <div class="platform-notice-dialog-body">
            <div id="platformNoticeModalMeta" class="platform-notice-dialog-meta"></div>
            <p id="platformNoticeModalMessage" class="platform-notice-dialog-message"></p>
            <div id="platformNoticeModalTime" class="platform-notice-dialog-time"></div>
        </div>

        <div class="platform-notice-dialog-footer">
            <button type="button" class="platform-notice-btn-secondary" data-close-notice-modal="1">Tutup</button>
            <a id="platformNoticeModalAction" href="#" class="platform-notice-btn-primary" hidden>Lihat Detail</a>
        </div>
    </div>
</dialog>

