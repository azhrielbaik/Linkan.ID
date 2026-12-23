<!-- ENGAGEMENT ALL TIME -->
<div class="card engagement-card">
    <div class="card-header desktop-only-card-header">
        <div class="card-title">{{ __('shortlink.engagement') }}</div>
        <div class="card-subtitle">{{ $shortlinks->total() }} {{ __('shortlink.results') }}</div>
    </div>

    <!-- Mobile List Subheader -->
    <div class="mobile-list-subheader">
        <span class="col-name">{{ __('shortlink.name_label') }} <i class="fas fa-sort"></i></span>
        <span class="col-actions">{{ __('shortlink.actions_label') }} <i class="fas fa-sort"></i></span>
    </div>

    <div class="engagement-list">
        @forelse($shortlinks as $link)
        <div class="engagement-item sl-card"
             data-id="{{ $link->id }}"
             data-title="{{ $link->title ?: $link->slug }}"
             data-description="{{ $link->description ?: '' }}"
             data-destination="{{ $link->destination }}"
             data-url="{{ url('/' . $link->slug) }}"
             data-created="{{ $link->created_at->format('d M Y, H:i') }}"
             data-updated="{{ $link->updated_at->format('d M Y, H:i') }}"
             data-slug="{{ $link->slug }}"
             data-has-password="{{ $link->hasPassword() ? '1' : '0' }}"
             data-password-recoverable="{{ $link->getPlaintextPassword() !== null ? '1' : '0' }}"
             data-password="{{ $link->getPlaintextPassword() ?? '' }}"
             data-expires="{{ $link->expires_at ? $link->expires_at->format('Y-m-d\TH:i') : '' }}"
        >
            <!-- Mobile Link Icon -->
            <div class="mobile-list-icon-container">
                <i class="fas fa-link"></i>
            </div>

            <div class="eng-info">
                <h4>
                    {{ $link->title ?: __('shortlink.untitled') . ' (' . $link->slug . ')' }}
                    @if($link->password)
                        <i class="fa-solid fa-lock" style="margin-left: 6px; color: #6b7280; font-size: 0.85em;" title="Password Protected"></i>
                    @endif
                    @if($link->expires_at)
                        <i class="fa-solid fa-clock" style="margin-left: 6px; color: #6b7280; font-size: 0.85em;" title="Time Limited"></i>
                    @endif
                </h4>
                <a href="{{ url('/' . $link->slug) }}" target="_blank" class="eng-link">Linkan.id/{{ $link->slug }}</a>
                <p>{{ Str::limit($link->destination, 60) }}</p>
                @if($link->description)
                <p class="eng-desc">{{ Str::limit($link->description, 60) }}</p>
                @endif
                <!-- Mobile Subtitle -->
                <span class="mobile-slug-text">Linkan.id/{{ $link->slug }}</span>
            </div>
            
            <!-- Desktop Actions -->
            <div class="eng-actions desktop-only-actions">
                <button type="button" class="btn-detail-text sl-btn--detail">{{ __('shortlink.detail') }}</button>
                <a href="{{ route('admin.shortlinks.analytics', $link) }}" class="btn-icon" title="Analytics"><i class="fas fa-chart-bar"></i></a>
                <button type="button" class="btn-icon sl-btn--copy" onclick="copySlugToClipboard('{{ url('/' . $link->slug) }}', this)" title="Copy Link"><i class="fas fa-copy"></i></button>
                <button type="button" class="btn-icon btn-icon--danger sl-btn--delete" title="{{ __('shortlink.delete_link') }}" aria-label="{{ __('shortlink.delete_link') }}"><i class="fas fa-trash-alt"></i></button>
            </div>

            <!-- Mobile Actions -->
            <div class="mobile-only-actions">
                <button type="button" class="mobile-action-circle-btn sl-btn--edit-direct" title="Edit" aria-label="Edit"><i class="fas fa-pencil-alt"></i></button>
                <button type="button"
                        id="sl-menu-trigger-{{ $link->id }}"
                        class="mobile-action-circle-btn sl-mobile-menu-trigger"
                        popovertarget="sl-mobile-menu-{{ $link->id }}"
                        aria-haspopup="menu"
                        aria-expanded="false"
                        title="{{ __('shortlink.actions_label') }}"
                        aria-label="{{ __('shortlink.actions_label') }}">
                    <i class="fas fa-ellipsis-h" aria-hidden="true"></i>
                </button>
                <div id="sl-mobile-menu-{{ $link->id }}" class="sl-mobile-menu" popover="auto">
                    <div focusgroup="menu nomemory" aria-labelledby="sl-menu-trigger-{{ $link->id }}">
                        <button type="button" class="sl-mobile-menu-item sl-btn--detail">
                            <i class="fas fa-eye" aria-hidden="true"></i>
                            <span>{{ __('shortlink.detail') }}</span>
                        </button>
                        <hr aria-hidden="true" class="sl-mobile-menu-sep">
                        <button type="button" class="sl-mobile-menu-item sl-mobile-menu-item--danger sl-btn--delete">
                            <i class="fas fa-trash-alt" aria-hidden="true"></i>
                            <span>{{ __('shortlink.delete') }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        @empty
        <div class="empty-state-container">
            <i class="fas fa-link empty-state-icon"></i>
            <p>{{ __('shortlink.no_shortlink') }}</p>
        </div>
        @endforelse
    </div>
    
    @if ($shortlinks->hasPages())
    <div id="shortlinksPaginationContainer" style="display: flex; justify-content: center; margin-top: 30px; width: 100%;">
        <div class="sl-pagination-container">
            @php
                $currentPage = $shortlinks->currentPage();
            @endphp
            
            @if (!$shortlinks->onFirstPage())
                <a href="{{ $shortlinks->appends(request()->except('page'))->previousPageUrl() }}" class="sl-page-btn" style="text-decoration: none;">
                    <span>{{ $currentPage - 1 }}</span>
                </a>
            @endif
            
            <button type="button" class="sl-page-btn active" style="pointer-events: none;">
                <span>{{ $currentPage }}</span>
            </button>
            
            @if ($shortlinks->hasMorePages())
                <a href="{{ $shortlinks->appends(request()->except('page'))->nextPageUrl() }}" class="sl-page-btn" style="text-decoration: none;">
                    <span>{{ $currentPage + 1 }}</span>
                </a>
            @endif
        </div>
    </div>
    @endif
</div>
