@extends("admin_seller.layouts.app")

@php
    $storeIndexCssVersion = file_exists(public_path('css/pages/digital-product-index.css'))
        ? filemtime(public_path('css/pages/digital-product-index.css'))
        : '1.0';
    $stockModalCssVersion = file_exists(public_path('css/admin/stock-adjust-modal.css'))
        ? filemtime(public_path('css/admin/stock-adjust-modal.css'))
        : '1.0';
    $storeIndexJsVersion = file_exists(public_path('js/pages/digital-product-index.js'))
        ? filemtime(public_path('js/pages/digital-product-index.js'))
        : '1.0';
    $stockModalJsVersion = file_exists(public_path('js/admin/stock-adjust-modal.js'))
        ? filemtime(public_path('js/admin/stock-adjust-modal.js'))
        : '1.0';
@endphp

@section("page_title", 'Toko Saya')

@push("styles")
<link rel="stylesheet" href="{{ asset('css/pages/beranda.css') }}">
<link rel="stylesheet" href="{{ asset('css/pages/digital-product-index.css') }}?v={{ $storeIndexCssVersion }}">
<link rel="stylesheet" href="{{ asset('css/admin/stock-adjust-modal.css') }}?v={{ $stockModalCssVersion }}">
@endpush

@section("content")
<div class="dashboard-beranda-page store-page">
    <div class="store-header-row">
        <h2>Produk Saya</h2>
        <div class="store-header-actions">
            <div class="store-search-box">
                <i class="fas fa-search" aria-hidden="true"></i>
                <input type="text" id="storeSearchInput" placeholder="Cari Produk..." aria-label="Cari Produk">
            </div>
            <a href="{{ route('admin.digital-products.create') }}" class="btn-create" data-turbo="false">
                <i class="fas fa-plus" aria-hidden="true"></i> Tambah
            </a>
        </div>
    </div>

    <div class="store-filter-chips" role="group" aria-label="Filter produk">
        <button type="button" class="store-filter-chip is-active" data-store-filter="all">Semua</button>
        <button type="button" class="store-filter-chip" data-store-filter="low_stock">Stok Menipis (1–5)</button>
        <button type="button" class="store-filter-chip" data-store-filter="out_of_stock">Stok Habis (0)</button>
        <button type="button" class="store-filter-chip" data-store-filter="unlimited">∞ Tak Terbatas</button>
        <button type="button" class="store-filter-chip" data-store-filter="unattached">Belum Dipasang</button>
    </div>

    <div class="store-product-grid">
        @forelse($products as $product)
            @include('admin_seller.features.digital-products.partials._product-card', [
                'product' => $product,
                'micrositeCounts' => $micrositeCounts,
            ])
        @empty
            <div class="store-empty-state">
                <i class="fas fa-store-slash store-empty-icon" aria-hidden="true"></i>
                <h4 class="store-empty-title">Toko Anda Masih Kosong</h4>
                <p class="store-empty-desc">Anda belum menambahkan produk digital apapun.</p>
                <a href="{{ route('admin.digital-products.create') }}" class="btn-create" data-turbo="false">
                    <i class="fas fa-plus" aria-hidden="true"></i> Tambah Produk Pertama
                </a>
            </div>
        @endforelse
    </div>
</div>

@include('admin_seller.partials._stock-adjust-modal')
@include('admin_seller.partials._delete-confirm-modal')
@endsection

@push('scripts')
<script src="{{ asset('js/admin/stock-adjust-modal.js') }}?v={{ $stockModalJsVersion }}"></script>
<script src="{{ asset('js/pages/digital-product-index.js') }}?v={{ $storeIndexJsVersion }}"></script>
@endpush
