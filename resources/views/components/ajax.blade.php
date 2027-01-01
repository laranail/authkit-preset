{{-- The bundled script that sends the auth forms with fetch, and the toasts it reports in. Off unless `ajax` is on. --}}
@if (config('laranail.authkit-preset.ajax.enabled', false))
    @php
        $assets = asset('vendor/laranail-authkit-preset');
        $messages = collect(['failed', 'throttled', 'expired', 'offline'])
            ->mapWithKeys(fn (string $key): array => [$key => __('laranail/authkit-preset::messages.ajax.' . $key)]);
    @endphp
    <link rel="stylesheet" href="{{ $assets }}/authkit-ajax.css">
    <div x-data="authkitToasts" data-authkit-ajax-root data-authkit-toasts aria-live="polite"
         data-messages="{{ $messages->toJson() }}"
         data-flash-status="{{ is_string(session('status')) ? session('status') : '' }}"
         data-flash-error="{{ is_string(session('error')) ? session('error') : '' }}">
        <template x-for="toast in toasts" :key="toast.id">
            <div class="authkit-toast" :data-kind="toast.kind" role="status">
                <span x-text="toast.text"></span>
                <button type="button" x-on:click="dismiss" aria-label="{{ __('laranail/authkit-preset::messages.ajax.dismiss') }}">&times;</button>
            </div>
        </template>
    </div>
    <script src="{{ $assets }}/authkit-ajax.js" defer></script>
    @if (config('laranail.authkit-preset.ajax.alpine', true))
        <script src="{{ $assets }}/alpine-csp.min.js" defer></script>
    @endif
@endif
