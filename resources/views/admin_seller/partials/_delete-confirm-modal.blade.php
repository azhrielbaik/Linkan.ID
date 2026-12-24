@props([
    'modalId' => 'storeDeleteConfirmModal',
    'titleId' => 'storeDeleteConfirmTitle',
    'confirmId' => 'btnConfirmStoreDelete',
    'defaultTitle' => 'Apakah Anda yakin ingin menghapus produk ini?',
    'cancelLabel' => 'Batal',
    'confirmLabel' => 'Ya, Hapus',
])

<div id="{{ $modalId }}" class="custom-confirm-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="{{ $titleId }}">
    <div class="custom-confirm-modal-box">
        <button type="button" class="custom-confirm-close-btn js-close-store-delete-modal" aria-label="Tutup">
            <i class="fas fa-times" aria-hidden="true"></i>
        </button>
        <div class="custom-confirm-icon-wrapper">
            <i class="fas fa-trash-alt" aria-hidden="true"></i>
        </div>
        <h3 class="custom-confirm-title" id="{{ $titleId }}">{{ $defaultTitle }}</h3>
        <div class="custom-confirm-actions">
            <button type="button" class="btn-custom-confirm-cancel js-close-store-delete-modal">{{ $cancelLabel }}</button>
            <button type="button" class="btn-custom-confirm-submit js-confirm-store-delete-modal" id="{{ $confirmId }}">{{ $confirmLabel }}</button>
        </div>
    </div>
</div>

