@php
    $hasStockLimit = $product->hasStockLimit();
    $stockQty = $hasStockLimit ? max(0, (int) ($product->quantity ?? 0)) : null;
    $stockStatus = match (true) {
        ! $hasStockLimit => 'unlimited',
        $stockQty <= 0 => 'out_of_stock',
        $stockQty <= 5 => 'low_stock',
        default => 'in_stock',
    };
    $micrositeCount = (int) ($micrositeCounts[$product->id] ?? 0);

    $reviewsCount = (int) ($product->reviews_count ?? 0);
    $avgRating = $reviewsCount > 0 ? (float) ($product->avg_rating ?? 0) : 0.0;
    $ratingLabel = $reviewsCount > 0
        ? 'Rating '.number_format($avgRating, 1).' dari 5 ('.$reviewsCount.' ulasan)'
        : 'Belum ada rating';
@endphp

<div class="store-product-card"
     data-stock-card-id="{{ $product->id }}"
     data-stock-status="{{ $stockStatus }}"
     data-microsite-count="{{ $micrositeCount }}"
     data-detail-url="{{ route('admin.digital-products.show', $product->id) }}">

    <form action="{{ route('admin.digital-products.destroy', $product->id) }}"
          method="POST"
          class="store-card-delete-form"
          data-delete-product-form
          data-product-title="{{ $product->title }}">
        @csrf
        @method('DELETE')
        <button type="button" class="btn-delete-float js-delete-store-product" title="Hapus Produk" aria-label="Hapus Produk">
            <i class="fas fa-trash" aria-hidden="true"></i>
        </button>
    </form>

    <div class="store-card-media">
        @include('admin_seller.features.digital-products.partials._stock-badge', [
            'product' => $product,
            'extraClass' => 'store-stock-overlay-badge',
        ])

        <div class="store-card-img-wrap">
            @if($product->image_url)
                <img src="{{ $product->image_url }}" alt="{{ $product->title }}">
            @else
                <div class="no-img"><i class="fas fa-image" aria-hidden="true"></i></div>
            @endif
        </div>

        <a href="{{ route('admin.digital-products.edit', $product->id) }}"
           class="store-floating-icon"
           data-turbo="false"
           title="Edit Produk"
           aria-label="Edit Produk">
            <i class="fas fa-pen" aria-hidden="true"></i>
        </a>
    </div>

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

        <div class="store-card-meta-row">
            <span class="store-microsite-chip">{{ $micrositeCount }} microsite</span>
        </div>
    </div>
</div>

