@php
    $noticesList = $platformNotices ?? [];
    $noticesCount = count($noticesList);
@endphp

<section class="platform-notices-section" aria-labelledby="platformNoticesHeading">
    <div class="section-header platform-notices-header">
        <div class="platform-notices-heading-group">
            <h3 id="platformNoticesHeading">Pemberitahuan Admin Platform</h3>
            @if($noticesCount > 0)
                <span class="platform-notices-count" aria-label="{{ $noticesCount }} pemberitahuan">{{ $noticesCount }}</span>
            @endif
        </div>
    </div>

    <div class="platform-notices-list">
        @forelse($noticesList as $notice)
            <button type="button"
                    class="platform-notice-row"
                    data-notice-card="1"
                    data-notice-payload='@json($notice)'>
                <span class="platform-notice-icon is-{{ $notice['severity'] }}" aria-hidden="true">
                    <i class="{{ $notice['icon'] }}"></i>
                </span>

                <span class="platform-notice-content">
                    <span class="platform-notice-title">{{ $notice['title'] }}</span>
                    <span class="platform-notice-meta">
                        <span class="platform-notice-category is-{{ $notice['severity'] }}">{{ $notice['category'] }}</span>
                        <span class="platform-notice-dot" aria-hidden="true">&middot;</span>
                        <span>{{ $notice['time_ago'] }}</span>
                    </span>
                </span>

                <span class="platform-notice-arrow" aria-hidden="true">
                    <i class="fas fa-chevron-right"></i>
                </span>
            </button>
        @empty
            <div class="platform-notices-empty">
                <i class="fas fa-circle-check" aria-hidden="true"></i>
                <span>Semua dalam kondisi aman</span>
            </div>
        @endforelse
    </div>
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
