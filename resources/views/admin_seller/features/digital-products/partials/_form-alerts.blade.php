@if (session('success'))
    <div class="product-form-alert alert-success">
        <i class="fas fa-check-circle alert-icon"></i>
        <span>{{ session('success') }}</span>
    </div>
@endif

@if (isset($errors) && $errors->any())
    <div class="product-form-alert alert-danger">
        <i class="fas fa-exclamation-circle alert-icon"></i>
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if (isset($product) && $product->verification_status === 'rejected')
    <div class="product-form-alert alert-warning">
        <i class="fas fa-exclamation-triangle alert-icon"></i>
        <span>{{ __('admin.product_rejected') }}</span>
    </div>
@endif

