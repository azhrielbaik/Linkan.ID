@extends('admin_seller.layouts.app')

@php
    $hasStockLimit = $product->hasStockLimit();
    $stockQty = $hasStockLimit ? max(0, (int) ($product->quantity ?? 0)) : null;
    $linkedMicrositesList = $linkedMicrosites ?? [];
    $linkedMicrositesCount = count($linkedMicrositesList);
    $openStockTab = request()->has('stock_page') || request()->query('tab') === 'stock-logs';
    $stockLogsTotal = isset($stockLogs) ? $stockLogs->total() : 0;

    $detailCssVersion = file_exists(public_path('css/pages/digital-product-detail.css'))
        ? filemtime(public_path('css/pages/digital-product-detail.css'))
        : '1.0';
    $stockModalCssVersion = file_exists(public_path('css/admin/stock-adjust-modal.css'))
        ? filemtime(public_path('css/admin/stock-adjust-modal.css'))
        : '1.0';
    $detailJsVersion = file_exists(public_path('js/pages/digital-product-detail.js'))
        ? filemtime(public_path('js/pages/digital-product-detail.js'))
        : '1.0';
    $stockModalJsVersion = file_exists(public_path('js/admin/stock-adjust-modal.js'))
        ? filemtime(public_path('js/admin/stock-adjust-modal.js'))
        : '1.0';
@endphp

@section('title', 'Detail Produk — ' . $product->title)
@section('page_title', 'Detail Produk Digital')

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/pages/digital-product-detail.css') }}?v={{ $detailCssVersion }}">
<link rel="stylesheet" href="{{ asset('css/admin/stock-adjust-modal.css') }}?v={{ $stockModalCssVersion }}">
@endpush

@section('content')
<div class="product-detail-admin">
    <div class="detail-back-bar">
        <a href="{{ route('admin.digital-products.index') }}" class="detail-back-link">
            <i class="fas fa-arrow-left" aria-hidden="true"></i> Kembali ke Toko
        </a>
    </div>

    <div class="product-top">
        <div class="product-left">
            <div class="main-img-wrap">
                <img id="mainDisplayImage" src="{{ $mainImage }}" alt="{{ $product->title }}">
            </div>
            <div class="thumbnail-gallery">
                @foreach($images as $index => $img)
                    @php $thumbUrl = resolveProductImageUrl($img); @endphp
                    <img src="{{ $thumbUrl }}"
                         alt="Thumbnail {{ $index + 1 }}"
                         class="{{ $index === 0 ? 'active' : '' }}"
                         onclick="changeProductImage(this, '{{ $thumbUrl }}')">
                @endforeach
            </div>
        </div>

        <div class="product-right">
            <div class="tags">
                @include('admin_seller.features.digital-products.partials._stock-badge', [
                    'product' => $product,
                    'extraClass' => 'tag-stock',
                    'includeInlineColors' => true,
                ])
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
                            <i class="fas fa-star" aria-hidden="true"></i>
                        @elseif ($i - $avgRating < 1 && $avgRating - floor($avgRating) >= 0.5)
                            <i class="fas fa-star-half-alt" aria-hidden="true"></i>
                        @else
                            <i class="far fa-star" aria-hidden="true"></i>
                        @endif
                    @endfor
                </div>
                <div class="reviews">
                    {{ $reviewCount > 0 ? number_format($avgRating, 1) . ' / 5.0' : 'Belum ada ulasan' }} ({{ $reviewCount }} ulasan)
                </div>
            </div>

            <div class="action-buttons">
                <a href="{{ route('admin.digital-products.edit', $product->id) }}" class="btn-buy btn-edit-product">
                    <i class="fas fa-pen" aria-hidden="true"></i> Edit Produk
                </a>
                <button type="button"
                        class="btn-buy btn-adjust-stock-outline"
                        data-stock-adjust-id="{{ $product->id }}"
                        data-product-title="{{ $product->title }}"
                        data-has-quantity-limit="{{ $hasStockLimit ? '1' : '0' }}"
                        data-quantity="{{ $hasStockLimit ? $stockQty : '' }}"
                        data-microsite-count="{{ $linkedMicrositesCount }}">
                    <i class="fas fa-boxes-stacked" aria-hidden="true"></i> Atur Stok
                </button>
            </div>

            <div class="linked-microsites-card">
                <div class="linked-microsites-title">
                    Dipasang di Microsite ({{ $linkedMicrositesCount }})
                </div>
                @if($linkedMicrositesCount > 0)
                    <div class="linked-microsites-list">
                        @foreach($linkedMicrositesList as $ms)
                            <a href="{{ $ms['edit_url'] }}" class="linked-microsite-pill">
                                <i class="fas fa-link linked-microsite-pill-icon" aria-hidden="true"></i>
                                <span>{{ $ms['label'] }}</span>
                                @if(isset($ms['is_visible']) && ! $ms['is_visible'])
                                    <span class="linked-microsite-hidden-tag">Tersembunyi</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @else
                    <p class="linked-microsites-empty">Produk ini belum dipasang di microsite manapun.</p>
                @endif
            </div>
        </div>
    </div>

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
            @include('admin_seller.features.digital-products.partials._show-reviews-tab')
        </div>

        <div id="tab-stock-logs" class="tab-content {{ $openStockTab ? 'active' : '' }}">
            @include('admin_seller.features.digital-products.partials._show-stock-logs-tab')
        </div>
    </div>
</div>

@include('admin_seller.partials._stock-adjust-modal')
@endsection

@push('scripts')
<script src="{{ asset('js/admin/stock-adjust-modal.js') }}?v={{ $stockModalJsVersion }}"></script>
<script src="{{ asset('js/pages/digital-product-detail.js') }}?v={{ $detailJsVersion }}"></script>
@endpush
