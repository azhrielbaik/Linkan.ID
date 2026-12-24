@extends("admin_seller.layouts.app")

@php
    $isEdit = isset($product);
    $pageTitle = $isEdit ? __('admin.edit_digital_product') : __('admin.add_digital_product');
    $formAction = $isEdit
        ? route('admin.digital-products.update', $product->id)
        : route('admin.digital-products.store');
    $productFormCssVersion = file_exists(public_path('css/pages/digital-product.css'))
        ? filemtime(public_path('css/pages/digital-product.css'))
        : '1.0';
    $productFormJsVersion = file_exists(public_path('js/pages/digital-product-form.js'))
        ? filemtime(public_path('js/pages/digital-product-form.js'))
        : '1.0';
    $productFormData = [
        'existingPhotos' => $existingPhotos ?? [],
        'cleanDescription' => $cleanDescription ?? '',
        'hasExistingPlatformFile' => ! empty($hasInitialPlatformFile),
        'indexUrl' => route('admin.digital-products.index'),
        'uploadDeliverableUrl' => route('admin.elements.digital-product.upload-deliverable', [], false),
        'selectFileText' => __('admin.select_file'),
    ];
@endphp

@section("page_title", $pageTitle)

@push("styles")
<link rel="stylesheet" href="{{ asset('css/pages/digital-product.css') }}?v={{ $productFormCssVersion }}">
<link rel="stylesheet" href="https://cdn.quilljs.com/1.3.6/quill.snow.css">
@endpush

@section("content")
<div class="dashboard-digital-product-page">
    <div class="page-header">
        <div class="header-title-group">
            <a href="{{ route('admin.digital-products.index') }}" class="btn-back-circle" title="Kembali ke Toko" aria-label="Kembali ke Toko">
                <i class="fas fa-arrow-left" aria-hidden="true"></i>
            </a>
            <h1 class="page-title">{{ $pageTitle }}</h1>
        </div>
        <a href="{{ route('admin.digital-products.index') }}" class="btn-back-link">
            <i class="fas fa-arrow-left" aria-hidden="true"></i> Kembali ke Toko
        </a>
    </div>

    @include('admin_seller.features.digital-products.partials._form-alerts')

    <form id="digitalProductForm"
          action="{{ $formAction }}"
          method="POST"
          enctype="multipart/form-data">
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif

        <div class="main-form-card">
            <div class="stepper-wrapper">
                <div class="stepper-item active" id="step1-indicator">
                    <div class="stepper-circle">
                        <i class="fas fa-check" id="step1-icon" style="display:none;" aria-hidden="true"></i>
                        <span id="step1-num">1</span>
                    </div>
                    <div class="stepper-label">Detail Produk</div>
                </div>
                <div class="stepper-line"></div>
                <div class="stepper-item" id="step2-indicator">
                    <div class="stepper-circle">
                        <i class="fas fa-check" id="step2-icon" style="display:none;" aria-hidden="true"></i>
                        <span id="step2-num">2</span>
                    </div>
                    <div class="stepper-label">Harga</div>
                </div>
            </div>

            @include('admin_seller.features.digital-products.partials._step1-details')
            @include('admin_seller.features.digital-products.partials._step2-pricing')
        </div>
    </form>
</div>

<script id="product-form-data" type="application/json">@json($productFormData)</script>
@endsection

@push("scripts")
<script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>
<script src="{{ asset('js/pages/digital-product-form.js') }}?v={{ $productFormJsVersion }}"></script>
@endpush
