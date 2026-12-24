@php
    $hasStockLimit = $product->hasStockLimit();
    $stockQty = $hasStockLimit ? max(0, (int) ($product->quantity ?? 0)) : null;

    $stockMeta = match (true) {
        ! $hasStockLimit => [
            'status' => 'unlimited',
            'label' => '∞ Tak Terbatas',
            'style' => 'color: #475569; background: #f1f5f9;',
        ],
        $stockQty <= 0 => [
            'status' => 'out_of_stock',
            'label' => 'Stok Habis',
            'style' => 'color: #dc2626; background: #fef2f2;',
        ],
        $stockQty <= 5 => [
            'status' => 'low_stock',
            'label' => "Menipis: {$stockQty} pcs",
            'style' => 'color: #d97706; background: #fffbeb;',
        ],
        default => [
            'status' => 'in_stock',
            'label' => "Stok: {$stockQty} pcs",
            'style' => 'color: #16a34a; background: #f0fdf4;',
        ],
    };

    $badgeClasses = trim('stock-badge-live is-'.$stockMeta['status'].' '.($extraClass ?? ''));
@endphp

<span class="{{ $badgeClasses }}"
      data-stock-badge-id="{{ $product->id }}"
      data-stock-status="{{ $stockMeta['status'] }}"
      @if(!empty($includeInlineColors)) style="{{ $stockMeta['style'] }}" @endif>{{ $stockMeta['label'] }}</span>

