@if($reviewCount === 0)
    <div class="review-empty-state">
        <i class="far fa-comment-dots" aria-hidden="true"></i>
        <p class="empty-title">Belum ada ulasan untuk produk ini.</p>
        <p class="empty-desc">Ulasan akan muncul setelah pembeli memberikan penilaian melalui email konfirmasi pembelian.</p>
    </div>
@else
    <div class="review-summary-card">
        <div class="review-summary-score">
            <div class="review-avg-number">{{ number_format($avgRating, 1) }}</div>
            <div class="review-stars-row">
                @for ($i = 1; $i <= 5; $i++)
                    <i class="{{ $i <= round($avgRating) ? 'fas' : 'far' }} fa-star" aria-hidden="true"></i>
                @endfor
            </div>
            <div class="review-total-count">{{ $reviewCount }} ulasan</div>
        </div>
        <div class="review-distribution-bars">
            @foreach ($ratingDistribution as $star => $data)
                <div class="review-bar-row">
                    <span class="star-num">{{ $star }}</span>
                    <i class="fas fa-star star-icon" aria-hidden="true"></i>
                    <div class="review-bar-track">
                        <div class="review-bar-fill" style="width: {{ $data['percent'] }}%;"></div>
                    </div>
                    <span class="star-count">{{ $data['count'] }}</span>
                </div>
            @endforeach
        </div>
    </div>

    <div class="reviews-list">
        @foreach ($reviews as $review)
            <div class="review-item">
                <div class="review-header">
                    <div class="review-avatar">{{ strtoupper(substr($review->buyer_name, 0, 1)) }}</div>
                    <div class="review-author-meta">
                        <div class="review-buyer-name">{{ $review->buyer_name }}</div>
                        <div class="review-stars-date">
                            @for ($i = 1; $i <= 5; $i++)
                                <i class="{{ $i <= $review->rating ? 'fas' : 'far' }} fa-star" aria-hidden="true"></i>
                            @endfor
                            <span class="review-time">{{ $review->created_at->diffForHumans() }}</span>
                        </div>
                    </div>
                </div>
                @if ($review->comment)
                    <p class="review-comment-body">"{{ $review->comment }}"</p>
                @endif
            </div>
        @endforeach
    </div>
@endif

