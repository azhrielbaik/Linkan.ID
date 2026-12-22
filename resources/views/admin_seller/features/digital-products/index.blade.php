@extends("admin_seller.layouts.app")

@section("page_title", 'Toko Saya')

@push("styles")
<link rel="stylesheet" href="{{ asset('css/pages/beranda.css') }}">
<link rel="stylesheet" href="{{ asset('css/admin/stock-adjust-modal.css') }}?v={{ file_exists(public_path('css/admin/stock-adjust-modal.css')) ? filemtime(public_path('css/admin/stock-adjust-modal.css')) : '1.0' }}">
<style>
    /* Header Layout */
    .store-header-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 24px;
    }
    .store-header-row h2 {
        font-size: 20px;
        font-weight: 800;
        color: #1e293b;
        margin: 0;
    }
    .store-header-actions {
        display: flex;
        gap: 16px;
        align-items: center;
    }
    
    /* Search Bar */
    .store-search-box {
        display: flex;
        align-items: center;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 8px 16px;
        width: 260px;
    }
    .store-search-box i {
        color: #94a3b8;
        font-size: 14px;
        margin-right: 8px;
    }
    .store-search-box input {
        border: none;
        outline: none;
        width: 100%;
        font-size: 13px;
        color: #1e293b;
    }
    .store-search-box input::placeholder {
        color: #cbd5e1;
    }

    .btn-create {
        background: #ED842C;
        color: #fff;
        padding: 9px 20px;
        border-radius: 8px;
        text-decoration: none;
        font-weight: 700;
        font-size: 13px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: 0.2s;
        border: none;
    }
    .btn-create:hover {
        background: #4a4bd1;
        color: #fff;
    }

    /* Grid Layout - 20% smaller cards (minmax 200px vs 250px) */
    .store-product-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
        gap: 18px;
        margin-bottom: 36px;
    }

    /* Card Design - ~20% more compact */
    .store-product-card {
        background: #fff;
        border-radius: 13px;
        box-shadow: 0 3px 12px rgba(0,0,0,0.02);
        display: flex;
        flex-direction: column;
        overflow: visible; /* To allow floating icon to pop out */
        border: 1px solid #f1f5f9;
        transition: transform 0.3s, box-shadow 0.3s;
        position: relative;
    }
    .store-product-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 10px 24px rgba(0,0,0,0.05);
    }
    
    .store-card-img-wrap {
        position: relative;
        width: 100%;
        padding-top: 100%; /* 1:1 Aspect ratio */
        border-radius: 13px 13px 0 0;
        background: #f8fafc;
        overflow: hidden; /* Contains the image */
    }
    .store-card-img-wrap img {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .store-card-img-wrap .no-img {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 32px;
        color: #cbd5e1;
    }
    
    /* Delete Button on top right (~20% smaller) */
    .btn-delete-float {
        position: absolute;
        top: 9px;
        right: 9px;
        width: 26px;
        height: 26px;
        font-size: 11px;
        background: rgba(255,255,255,0.9);
        color: #ef4444;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        border: none;
        cursor: pointer;
        opacity: 0;
        transition: 0.2s;
        box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        z-index: 10;
    }
    .store-product-card:hover .btn-delete-float {
        opacity: 1;
    }
    .btn-delete-float:hover {
        background: #ef4444;
        color: #fff;
    }

    /* Floating Edit Icon (~20% smaller) */
    .store-floating-icon {
        position: absolute;
        bottom: -13px;
        right: 14px;
        width: 26px;
        height: 26px;
        background: #ED842C;
        color: #fff;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 3px 8px rgba(90,91,241,0.25);
        border: 2px solid #fff;
        z-index: 10;
        text-decoration: none;
        transition: transform 0.2s;
    }
    .store-floating-icon i {
        font-size: 10px !important;
    }
    .store-floating-icon:hover {
        transform: scale(1.1);
        color: #fff;
    }

    /* Card Content (~20% more compact) */
    .store-card-content {
        padding: 18px 15px 15px 15px;
        display: flex;
        flex-direction: column;
    }
    .store-card-title {
        font-size: 13px;
        font-weight: 700;
        color: #1e293b;
        margin: 0 0 8px 0;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    
    .store-card-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .store-card-price-col {
        display: flex;
        align-items: center;
        gap: 5px;
    }
    .store-price-main {
        font-size: 12.5px;
        font-weight: 800;
        color: #1e293b;
    }
    .store-price-strike {
        font-size: 10px;
        font-weight: 600;
        color: #94a3b8;
        text-decoration: line-through;
    }
    
    .store-card-rating {
        display: flex;
        gap: 2px;
        font-size: 10px;
    }
    .star-filled {
        color: #fbbf24;
    }
    .star-empty {
        color: #cbd5e1;
    }

    @media (max-width: 768px) {
        .store-header-row {
            flex-direction: column;
            align-items: flex-start;
            gap: 14px;
            margin-bottom: 20px;
        }
        .store-header-actions {
            width: 100%;
            display: flex;
            gap: 10px;
            align-items: center;
        }
        .store-search-box {
            flex: 1;
            width: auto;
        }
        .btn-create {
            text-align: center;
            justify-content: center;
            white-space: nowrap;
            padding: 9px 14px;
        }

        /* 2-Column Mobile Grid for Store Product Cards (~20% more compact) */
        .store-product-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 10px !important;
            margin-bottom: 24px;
        }

        .store-product-card {
            border-radius: 10px !important;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.03) !important;
        }

        .store-card-img-wrap {
            border-radius: 10px 10px 0 0 !important;
        }

        .store-card-img-wrap .no-img {
            font-size: 22px !important;
        }

        /* Floating Delete button on mobile */
        .btn-delete-float {
            top: 5px !important;
            right: 5px !important;
            width: 22px !important;
            height: 22px !important;
            font-size: 9.5px !important;
            opacity: 0.9 !important;
        }

        /* Floating Edit Icon on mobile */
        .store-floating-icon {
            bottom: -10px !important;
            right: 8px !important;
            width: 22px !important;
            height: 22px !important;
        }
        .store-floating-icon i {
            font-size: 9px !important;
        }

        /* Card Content on mobile */
        .store-card-content {
            padding: 10px 7px 8px 7px !important;
        }

        .store-card-title {
            font-size: 11.5px !important;
            line-height: 1.35 !important;
            margin: 0 0 5px 0 !important;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            white-space: normal !important;
            height: 2.7em;
            word-break: break-word;
        }

        .store-card-footer {
            flex-direction: column !important;
            align-items: flex-start !important;
            gap: 3px !important;
        }

        .store-card-price-col {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            gap: 3px;
        }

        .store-price-main {
            font-size: 11.5px !important;
            font-weight: 800;
        }

        .store-price-strike {
            font-size: 9.5px !important;
        }

        .store-card-rating {
            font-size: 8.5px !important;
            gap: 1.5px !important;
        }
    }

    /* Dark Mode Support */
    html.dark .store-product-card {
        background: #1c212e !important;
        border-color: #2a3241 !important;
    }
    html.dark .store-card-img-wrap {
        background: #141824 !important;
    }
    html.dark .store-card-title,
    html.dark .store-price-main,
    html.dark .store-header-row h2 {
        color: #ffffff !important;
    }
    html.dark .store-search-box {
        background: #1c212e !important;
        border-color: #2a3241 !important;
    }
    html.dark .store-search-box input {
        background: transparent !important;
        color: #ffffff !important;
    }
    html.dark .star-empty {
        color: #475569;
    }

    .store-filter-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 18px;
    }
    .store-filter-chip {
        padding: 6px 13px;
        border-radius: 999px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #475569;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        transition: border-color 0.15s ease, background-color 0.15s ease, color 0.15s ease;
    }
    .store-filter-chip.is-active {
        border-color: #f97316;
        background: #fff7ed;
        color: #c2410c;
    }
    .store-stock-overlay-badge {
        position: absolute;
        top: 8px;
        left: 8px;
        z-index: 2;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.08);
    }
    .store-card-meta-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 6px;
        margin-top: 8px;
        padding-top: 8px;
        border-top: 1px solid #f1f5f9;
    }
    .store-microsite-chip {
        font-size: 10.5px;
        font-weight: 700;
        color: #64748b;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        padding: 3px 7px;
        border-radius: 999px;
        white-space: nowrap;
    }
    html.dark .store-filter-chip,
    html.dark .store-microsite-chip {
        background: #1c212e;
        border-color: #2a3241;
        color: #cbd5e1;
    }
    html.dark .store-filter-chip.is-active {
        background: rgba(249, 115, 22, 0.15);
        border-color: #f97316;
        color: #fdba74;
    }
    html.dark .store-card-meta-row {
        border-top-color: #2a3241;
    }
</style>
@endpush

@section("content")
<div class="dashboard-beranda-page" style="padding-top: 10px;">

    <!-- Top Header matched to design -->
    <div class="store-header-row">
        <h2>Produk Saya</h2>
        <div class="store-header-actions">
            <div class="store-search-box">
                <i class="fas fa-search"></i>
                <input type="text" id="storeSearchInput" placeholder="Cari Produk..." oninput="filterStoreProducts(this.value)">
            </div>
            <a href="{{ route('admin.digital-products.create') }}" class="btn-create" data-turbo="false">
                <i class="fas fa-plus"></i> Tambah
            </a>
        </div>
    </div>

    <!-- Quick Stock & Attachment Filter Chips -->
    <div class="store-filter-chips" role="group" aria-label="Filter produk">
        <button type="button" class="store-filter-chip is-active" data-store-filter="all" onclick="setStoreFilter('all', this)">Semua</button>
        <button type="button" class="store-filter-chip" data-store-filter="low_stock" onclick="setStoreFilter('low_stock', this)">Stok Menipis (1–5)</button>
        <button type="button" class="store-filter-chip" data-store-filter="out_of_stock" onclick="setStoreFilter('out_of_stock', this)">Stok Habis (0)</button>
        <button type="button" class="store-filter-chip" data-store-filter="unlimited" onclick="setStoreFilter('unlimited', this)">∞ Tak Terbatas</button>
        <button type="button" class="store-filter-chip" data-store-filter="unattached" onclick="setStoreFilter('unattached', this)">Belum Dipasang</button>
    </div>

    <!-- Product Grid -->
    <div class="store-product-grid">
        @forelse($products as $product)
            @php
                $hasStockLimit = $product->hasStockLimit();
                $stockQty = $hasStockLimit ? max(0, (int) ($product->quantity ?? 0)) : null;
                $stockStatus = ! $hasStockLimit ? 'unlimited' : ($stockQty <= 0 ? 'out_of_stock' : ($stockQty <= 5 ? 'low_stock' : 'in_stock'));
                $stockLabel = match ($stockStatus) {
                    'unlimited' => '∞ Tak Terbatas',
                    'out_of_stock' => 'Stok Habis',
                    'low_stock' => "Menipis: {$stockQty} pcs",
                    default => "Stok: {$stockQty} pcs",
                };
                $micrositeCount = (int) ($micrositeCounts[$product->id] ?? 0);
            @endphp
            <div class="store-product-card"
                 data-stock-card-id="{{ $product->id }}"
                 data-stock-status="{{ $stockStatus }}"
                 data-microsite-count="{{ $micrositeCount }}"
                 onclick="window.location.href = '{{ route('admin.digital-products.show', $product->id) }}'"
                 style="cursor: pointer;">
                
                <!-- Delete Form (appears on hover) -->
                <form action="{{ route('admin.digital-products.destroy', $product->id) }}" method="POST" style="margin:0;" onsubmit="event.stopPropagation(); return confirm('Apakah Anda yakin ingin menghapus produk ini?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-delete-float" title="Hapus Produk" onclick="event.stopPropagation();">
                        <i class="fas fa-trash"></i>
                    </button>
                </form>

                <!-- Image Section -->
                <div style="position: relative;">
                    <span class="stock-badge-live is-{{ $stockStatus }} store-stock-overlay-badge"
                          data-stock-badge-id="{{ $product->id }}"
                          data-stock-status="{{ $stockStatus }}">{{ $stockLabel }}</span>
                    <div class="store-card-img-wrap">
                        @if($product->image_url)
                            <img src="{{ $product->image_url }}" alt="{{ $product->title }}">
                        @else
                            <div class="no-img"><i class="fas fa-image"></i></div>
                        @endif
                    </div>
                    <!-- Floating Edit Button -->
                    <a href="{{ route('admin.digital-products.edit', $product->id) }}" class="store-floating-icon" data-turbo="false" title="Edit Produk" onclick="event.stopPropagation();">
                        <i class="fas fa-pen" style="font-size: 12px;"></i>
                    </a>
                </div>

                <!-- Content Section -->
                <div class="store-card-content">
                    <h4 class="store-card-title">{{ $product->title }}</h4>
                    
                    <div class="store-card-footer">
                        <div class="store-card-price-col">
                            @if($product->sale_price && $product->sale_price < $product->price)
                                <span class="store-price-main">Rp {{ number_format($product->sale_price, 0, ',', '.') }}</span>
                                <span class="store-price-strike">Rp {{ number_format($product->price, 0, ',', '.') }}</span>
                            @else
                                <span class="store-price-main">Rp {{ number_format($product->price, 0, ',', '.') }}</span>
                            @endif
                        </div>
                        
                        @php
                            $reviewsCount = (int) ($product->reviews_count ?? 0);
                            $avgRating = $reviewsCount > 0 ? (float) ($product->avg_rating ?? 0) : 0.0;
                            $ratingLabel = $reviewsCount > 0
                                ? 'Rating ' . number_format($avgRating, 1) . ' dari 5 (' . $reviewsCount . ' ulasan)'
                                : 'Belum ada rating';
                        @endphp
                        <div class="store-card-rating" title="{{ $ratingLabel }}" aria-label="{{ $ratingLabel }}">
                            @for ($i = 1; $i <= 5; $i++)
                                @if ($reviewsCount > 0 && $i <= floor($avgRating))
                                    <i class="fas fa-star star-filled" aria-hidden="true"></i>
                                @elseif ($reviewsCount > 0 && ($i - $avgRating) < 1 && ($avgRating - floor($avgRating)) >= 0.5)
                                    <i class="fas fa-star-half-alt star-filled" aria-hidden="true"></i>
                                @else
                                    <i class="far fa-star star-empty" aria-hidden="true"></i>
                                @endif
                            @endfor
                        </div>
                    </div>

                    <div class="store-card-meta-row" onclick="event.stopPropagation();">
                        <span class="store-microsite-chip">{{ $micrositeCount }} microsite</span>
                    </div>
                </div>

            </div>
        @empty
            <div style="grid-column: 1 / -1; text-align: center; padding: 60px 20px; background: #fff; border-radius: 16px; border: 1px dashed #cbd5e1; color: #64748b;">
                <i class="fas fa-store-slash" style="font-size: 32px; color: #cbd5e1; margin-bottom: 16px; display: block;"></i>
                <h4 style="font-size: 16px; color: #1e293b; margin-bottom: 8px; font-weight: 700;">Toko Anda Masih Kosong</h4>
                <p style="font-size: 14px; margin-bottom: 20px;">Anda belum menambahkan produk digital apapun.</p>
                <a href="{{ route('admin.digital-products.create') }}" class="btn-create" data-turbo="false">
                    <i class="fas fa-plus"></i> Tambah Produk Pertama
                </a>
            </div>
        @endforelse
    </div>

</div>

@include('admin_seller.partials._stock-adjust-modal')
@endsection

@push('scripts')
<script src="{{ asset('js/admin/stock-adjust-modal.js') }}?v={{ file_exists(public_path('js/admin/stock-adjust-modal.js')) ? filemtime(public_path('js/admin/stock-adjust-modal.js')) : '1.0' }}"></script>
<script>
let currentStoreFilter = 'all';

function setStoreFilter(filter, btn) {
    currentStoreFilter = filter;
    document.querySelectorAll('.store-filter-chip').forEach(chip => chip.classList.remove('is-active'));
    if (btn) btn.classList.add('is-active');
    filterStoreProducts(document.getElementById('storeSearchInput')?.value || '');
}

function filterStoreProducts(query) {
    const q = (query || '').toLowerCase().trim();
    const cards = document.querySelectorAll('.store-product-grid .store-product-card');
    cards.forEach(card => {
        const titleEl = card.querySelector('.store-card-title');
        const title = titleEl ? titleEl.textContent.toLowerCase() : '';
        const matchesQuery = !q || title.includes(q);
        const status = card.dataset.stockStatus || '';
        const micrositeCount = parseInt(card.dataset.micrositeCount || '0', 10);

        const matchesFilter = currentStoreFilter === 'all'
            || (currentStoreFilter === 'unattached' && micrositeCount === 0)
            || status === currentStoreFilter;

        card.style.display = (matchesQuery && matchesFilter) ? '' : 'none';
    });
}
window.addEventListener('stock:updated', function () {
    filterStoreProducts(document.getElementById('storeSearchInput')?.value || '');
});
</script>
@endpush
