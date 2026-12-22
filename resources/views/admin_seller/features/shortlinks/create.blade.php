@extends("admin_seller.layouts.app")

@section("page_title", "Shortlink")

@push("styles")
<link rel="stylesheet" href="{{ asset('css/pages/shortlink-create.css') }}?v={{ file_exists(public_path('css/pages/shortlink-create.css')) ? filemtime(public_path('css/pages/shortlink-create.css')) : '1.0' }}">
@endpush

@section("content")
<div class="dashboard-wrapper">






    <div class="dashboard-grid">
        <!-- LEFT COLUMN -->
        <div class="left-col">
            @include('admin_seller.features.shortlinks.partials._stat-chart')
            @include('admin_seller.features.shortlinks.partials._search-filter')

        </div>

        @include('admin_seller.features.shortlinks.partials._create-form')
    </div>

            @include('admin_seller.features.shortlinks.partials._list-items')
</div>

<!-- PANEL OVERLAY -->
<div id="sl-overlay"></div>

<!-- SLIDE OUT PANEL -->
@include('admin_seller.features.shortlinks.partials._side-panel')

@include('admin_seller.features.shortlinks.partials._delete-dialog')

@endsection

@push("scripts")
<script>
    window.ShortlinkConfig = {
        translations: {
            copied: "{{ __('shortlink.copied') }}",
            password_protected: "{{ __('shortlink.password_protected') }}",
            pub_link: "{{ __('shortlink.pub_link') }}",
            expired_label: "{{ __('shortlink.expired_label') }}",
            no_time_limit: "{{ __('shortlink.no_time_limit') }}",
            desc_placeholder: "{{ __('shortlink.desc_placeholder') }}"
        },
        routes: {
            updateBase: "{{ route('admin.shortlinks.index', [], false) }}"
        }
    };
</script>
<script src="{{ asset('js/pages/shortlink.js') }}?v={{ file_exists(public_path('js/pages/shortlink.js')) ? filemtime(public_path('js/pages/shortlink.js')) : '1.0' }}"></script>
@endpush
