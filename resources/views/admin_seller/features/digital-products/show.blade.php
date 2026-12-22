@extends('admin_seller.layouts.app')

@section('title', 'Detail Produk — ' . $product->title)
@section('page_title', 'Detail Produk Digital')

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/pages/digital-product-detail.css') }}?v={{ file_exists(public_path('css/pages/digital-product-detail.css')) ? filemtime(public_path('css/pages/digital-product-detail.css')) : '1.0' }}">
<link rel="stylesheet" href="{{ asset('css/admin/stock-adjust-modal.css') }}?v={{ file_exists(public_path('css/admin/stock-adjust-modal.css')) ? filemtime(public_path('css/admin/stock-adjust-modal.css')) : '1.0' }}">
@endpush

@section('content')
<div class="product-detail-admin">
    {{-- Tombol Kembali --}}
    <div class="detail-back-bar">
        <a href="{{ route('admin.digital-products.index') }}" class="detail-back-link">
            <i class="fas fa-arrow-left"></i> Kembali ke Toko
        </a>
    </div>

    {{-- Grid Atas: Media & Info Pembelian --}}
    <div class="product-top">
        <div class="product-left">
            <div class="main-img-wrap">
                <img id="mainDisplayImage" src="{{ $mainImage }}" alt="{{ $product->title }}">
            </div>
            <div class="thumbnail-gallery">
                @foreach($images as $index => $img)
                    <img src="{{ resolveProductImageUrl($img) }}" 
                         alt="Thumbnail {{ $index + 1 }}" 
                         class="{{ $index === 0 ? 'active' : '' }}" 
                         onclick="changeProductImage(this, '{{ resolveProductImageUrl($img) }}')">
                @endforeach
            </div>
        </div>

        <div class="product-right">
            @php
                $hasStockLimit = $product->hasStockLimit();
                $stockQty = $hasStockLimit ? max(0, (int) ($product->quantity ?? 0)) : null;
                if (! $hasStockLimit) {
                    $stockStatus = 'unlimited';
                    $stockBadgeText = '∞ Tak Terbatas';
                    $stockBadgeStyle = 'color: #475569; background: #f1f5f9;';
                } elseif ($product->isOutOfStock()) {
                    $stockStatus = 'out_of_stock';
                    $stockBadgeText = 'Stok Habis';
                    $stockBadgeStyle = 'color: #dc2626; background: #fef2f2;';
                } elseif ($stockQty <= 5) {
                    $stockStatus = 'low_stock';
                    $stockBadgeText = 'Menipis: '.$stockQty.' pcs';
                    $stockBadgeStyle = 'color: #d97706; background: #fffbeb;';
                } else {
                    $stockStatus = 'in_stock';
                    $stockBadgeText = 'Stok: '.$stockQty.' pcs';
                    $stockBadgeStyle = 'color: #16a34a; background: #f0fdf4;';
                }
            @endphp
            <div class="tags">
                <span class="tag-stock stock-badge-live is-{{ $stockStatus }}"
                      data-stock-badge-id="{{ $product->id }}"
                      data-stock-status="{{ $stockStatus }}"
                      style="{{ $stockBadgeStyle }}">{{ $stockBadgeText }}</span>
                <span class="tag-category">Digital Product</span>
            </div>
            
            <h1 class="title">{{ $product->title }}</h1>
            <p class="short-desc">{{ Str::limit(strip_tags($product->description), 100) }}</p>
            
            <div class="price-wrap">
                <div class="price-current">Rp {{ number_format($currentPrice, 0, ',', '.') }}</div>
                @if($originalPrice > $currentPrice)
                    <div class="price-old">Rp {{ number_format($originalPrice, 0, ',', '.') }}</div>
                @endif
            </div>
            
            <div class="rating-wrap">
                <div class="stars">
                    @for ($i = 1; $i <= 5; $i++)
                        @if ($i <= floor($avgRating))
                            <i class="fas fa-star"></i>
                        @elseif ($i - $avgRating < 1 && $avgRating - floor($avgRating) >= 0.5)
                            <i class="fas fa-star-half-alt"></i>
                        @else
                            <i class="far fa-star"></i>
                        @endif
                    @endfor
                </div>
                <div class="reviews">
                    {{ $reviewCount > 0 ? number_format($avgRating, 1) . ' / 5.0' : 'Belum ada ulasan' }} ({{ $reviewCount }} ulasan)
                </div>
            </div>
            
            <div class="action-buttons" style="display: flex; gap: 10px; flex-wrap: wrap;">
                <a href="{{ route('admin.digital-products.edit', $product->id) }}" class="btn-buy btn-edit-product">
                    <i class="fas fa-pen"></i> Edit Produk
                </a>
                <button type="button"
                        class="btn-buy"
                        style="background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; cursor: pointer;"
                        data-stock-adjust-id="{{ $product->id }}"
                        data-product-title="{{ $product->title }}"
                        data-has-quantity-limit="{{ $hasStockLimit ? '1' : '0' }}"
                        data-quantity="{{ $hasStockLimit ? $stockQty : '' }}"
                        data-microsite-count="{{ count($linkedMicrosites ?? []) }}">
                    <i class="fas fa-boxes-stacked"></i> Atur Stok
                </button>
            </div>

            <div style="margin-top: 18px; padding: 14px; border: 1px solid #e2e8f0; border-radius: 12px; background: #f8fafc;">
                <div style="font-size: 12px; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 8px;">
                    Dipasang di Microsite ({{ count($linkedMicrosites ?? []) }})
                </div>
                @if(!empty($linkedMicrosites))
                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                        @foreach($linkedMicrosites as $ms)
                            <a href="{{ $ms['edit_url'] }}" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border-radius: 8px; background: #ffffff; border: 1px solid #e2e8f0; color: #0f172a; font-size: 12.5px; font-weight: 600; text-decoration: none;">
                                <i class="fas fa-link" style="color: #f97316; font-size: 11px;"></i>
                                <span>{{ $ms['label'] }}</span>
                                @if(isset($ms['is_visible']) && ! $ms['is_visible'])
                                    <span style="font-size: 10.5px; font-weight: 600; color: #64748b; background: #f1f5f9; padding: 1px 6px; border-radius: 999px;">Tersembunyi</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @else
                    <p style="margin: 0; font-size: 12.5px; color: #64748b;">Produk ini belum dipasang di microsite manapun.</p>
                @endif
            </div>
        </div>
    </div>

    {{-- Section Bawah: Tabs Deskripsi, Review & Riwayat Stok --}}
    @php
        $openStockTab = request()->has('stock_page') || request()->query('tab') === 'stock-logs';
        $stockLogsTotal = isset($stockLogs) ? $stockLogs->total() : 0;
    @endphp
    <div class="bottom-section">
        <div class="tabs">
            <div class="tab {{ $openStockTab ? '' : 'active' }}" data-tab="description" onclick="switchProductTab('description', this)">Description</div>
            <div class="tab" data-tab="reviews" onclick="switchProductTab('reviews', this)">Reviews ({{ $reviewCount }})</div>
            <div class="tab {{ $openStockTab ? 'active' : '' }}" data-tab="stock-logs" onclick="switchProductTab('stock-logs', this)">Riwayat Stok ({{ $stockLogsTotal }})</div>
        </div>
        
        <div id="tab-description" class="tab-content {{ $openStockTab ? '' : 'active' }}">
            {!! $product->description !!}
        </div>
        
        <div id="tab-reviews" class="tab-content">
            @if($reviewCount === 0)
                <div class="review-empty-state">
                    <i class="far fa-comment-dots"></i>
                    <p class="empty-title">Belum ada ulasan untuk produk ini.</p>
                    <p class="empty-desc">Ulasan akan muncul setelah pembeli memberikan penilaian melalui email konfirmasi pembelian.</p>
                </div>
            @else
                <div class="review-summary-card">
                    <div class="review-summary-score">
                        <div class="review-avg-number">{{ number_format($avgRating, 1) }}</div>
                        <div class="review-stars-row">
                            @for ($i = 1; $i <= 5; $i++)
                                <i class="{{ $i <= round($avgRating) ? 'fas' : 'far' }} fa-star"></i>
                            @endfor
                        </div>
                        <div class="review-total-count">{{ $reviewCount }} ulasan</div>
                    </div>
                    <div class="review-distribution-bars">
                        @foreach ($ratingDistribution as $star => $data)
                            <div class="review-bar-row">
                                <span class="star-num">{{ $star }}</span>
                                <i class="fas fa-star star-icon"></i>
                                <div class="review-bar-track">
                                    <div class="review-bar-fill" style="width: {{ $data['percent'] }}%;"></div>
                                </div>
                                <span class="star-count">{{ $data['count'] }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Daftar Ulasan Pembeli --}}
                <div class="reviews-list">
                    @foreach ($reviews as $review)
                        <div class="review-item">
                            <div class="review-header">
                                <div class="review-avatar">{{ strtoupper(substr($review->buyer_name, 0, 1)) }}</div>
                                <div class="review-author-meta">
                                    <div class="review-buyer-name">{{ $review->buyer_name }}</div>
                                    <div class="review-stars-date">
                                        @for ($i = 1; $i <= 5; $i++)
                                            <i class="{{ $i <= $review->rating ? 'fas' : 'far' }} fa-star"></i>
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
        </div>

        <div id="tab-stock-logs" class="tab-content {{ $openStockTab ? 'active' : '' }}">
            @if(!isset($stockLogs) || $stockLogs->isEmpty())
                <div class="review-empty-state">
                    <i class="fas fa-clock-rotate-left"></i>
                    <p class="empty-title">Belum ada riwayat perubahan stok.</p>
                    <p class="empty-desc">Setiap penyesuaian stok manual maupun pengurangan otomatis dari pembelian akan tercatat di sini.</p>
                </div>
            @else
                <div class="stock-logs-table-wrap">
                    <table class="stock-logs-table">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Jenis</th>
                                <th>Perubahan</th>
                                <th>Stok (Sebelum → Sesudah)</th>
                                <th>Aktor</th>
                                <th>Catatan / Referensi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($stockLogs as $log)
                                @php
                                    $typeMeta = match($log->type) {
                                        'increment' => ['label' => 'Tambah', 'icon' => 'fa-plus', 'class' => 'is-increment'],
                                        'decrement' => ['label' => 'Kurangi', 'icon' => 'fa-minus', 'class' => 'is-decrement'],
                                        'sale' => ['label' => 'Terjual', 'icon' => 'fa-shopping-bag', 'class' => 'is-sale'],
                                        default => ['label' => 'Opname / Set', 'icon' => 'fa-equals', 'class' => 'is-set'],
                                    };
                                    $beforeLabel = $log->before_qty === null ? '∞' : number_format($log->before_qty, 0, ',', '.');
                                    $afterLabel = $log->after_qty === null ? '∞' : number_format($log->after_qty, 0, ',', '.');
                                    $deltaPrefix = $log->delta > 0 ? '+' : '';
                                    $deltaDisplay = ($log->after_qty === null && $log->delta === 0)
                                        ? '∞'
                                        : $deltaPrefix.$log->delta;
                                @endphp
                                <tr>
                                    <td class="stock-log-time">{{ optional($log->created_at)->format('d M Y, H:i') }}</td>
                                    <td>
                                        <span class="stock-log-badge {{ $typeMeta['class'] }}">
                                            <i class="fas {{ $typeMeta['icon'] }}"></i>
                                            {{ $typeMeta['label'] }}
                                        </span>
                                    </td>
                                    <td class="stock-log-delta {{ $typeMeta['class'] }}">{{ $deltaDisplay }}</td>
                                    <td class="stock-log-qty">{{ $beforeLabel }} → <strong>{{ $afterLabel }}</strong></td>
                                    <td class="stock-log-actor">
                                        @if($log->actor)
                                            {{ $log->actor->name }}
                                        @elseif($log->type === 'sale')
                                            Sistem / Pembeli
                                        @else
                                            Sistem
                                        @endif
                                    </td>
                                    <td class="stock-log-note">
                                        {{ $log->reason ?: '-' }}
                                        @if($log->reference_id)
                                            <span class="stock-log-ref">{{ $log->reference_id }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($stockLogs->hasPages())
                    <div class="stock-logs-pagination">
                        {{ $stockLogs->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
</div>

@include('admin_seller.partials._stock-adjust-modal')
@endsection

@push('scripts')
<script src="{{ asset('js/admin/stock-adjust-modal.js') }}?v={{ file_exists(public_path('js/admin/stock-adjust-modal.js')) ? filemtime(public_path('js/admin/stock-adjust-modal.js')) : '1.0' }}"></script>
<script>
    function changeProductImage(el, src) {
        const main = document.getElementById('mainDisplayImage');
        if (main) main.src = src;
        document.querySelectorAll('.thumbnail-gallery img').forEach(img => img.classList.remove('active'));
        if (el) el.classList.add('active');
    }
    
    function switchProductTab(tabId, el) {
        document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
        document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
        if (el) el.classList.add('active');
        const target = document.getElementById('tab-' + tabId);
        if (target) target.classList.add('active');
    }
</script>
@endpush
