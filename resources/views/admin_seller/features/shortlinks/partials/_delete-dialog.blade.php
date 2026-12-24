<dialog id="sl-delete-dialog" class="sl-delete-dialog" aria-labelledby="sl-delete-dialog-title" closedby="any">
    <div class="sl-delete-dialog-body">
        <button type="button" class="sl-delete-close-btn" data-close-delete-dialog aria-label="{{ __('shortlink.cancel') }}">
            <i class="fas fa-times" aria-hidden="true"></i>
        </button>
        <div class="sl-delete-dialog-icon" aria-hidden="true">
            <i class="fas fa-trash-alt"></i>
        </div>
        <h1 id="sl-delete-dialog-title" class="sl-delete-dialog-title"
            data-template="{{ __('shortlink.delete_confirm_desc') }}">
            {{ __('shortlink.delete_confirm_title') }}
        </h1>
        <div class="sl-delete-dialog-actions">
            <button type="button" class="sl-delete-btn-cancel" data-close-delete-dialog autofocus>{{ __('shortlink.cancel') }}</button>
            <form id="sl-delete-form" method="POST" class="sl-delete-action-form" data-turbo="false"
                  data-delete-url-template="{{ route('admin.shortlinks.destroy', ['shortlink' => '__ID__'], false) }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="sl-delete-btn-confirm">{{ __('shortlink.delete_confirm_btn') }}</button>
            </form>
        </div>
    </div>
</dialog>
