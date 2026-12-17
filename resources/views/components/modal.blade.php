{{--
    A dialog on the platform's own <dialog> element: focus is trapped, Escape closes it, the page behind
    is inert and the backdrop is drawn by the browser. No framework needed.

    <x-laranail-authkit-preset::modal id="confirm" title="Confirm" :open="true" close-url="/settings">
        body
        <x-slot:footer> buttons </x-slot:footer>
    </x-laranail-authkit-preset::modal>

    `open` shows it on load (and, with no JavaScript, shows it as a plain panel). `close-url` is where
    Cancel, the X, Escape and a click on the backdrop go, which is right for a page that exists only to
    hold the modal; without it they just close the dialog. Open one from a button with data-modal-open="id".
--}}
@props(['id', 'title', 'open' => false, 'closeUrl' => null, 'width' => 'max-w-xl', 'closeLabel' => 'Close'])
<dialog id="{{ $id }}"
        aria-labelledby="{{ $id }}-title"
        @if ($open) open data-modal-open-on-load @endif
        @if ($closeUrl) data-modal-close-url="{{ $closeUrl }}" @endif
        {{ $attributes->merge(['class' => "m-auto w-[calc(100%-2rem)] {$width} overflow-hidden rounded-xl bg-white p-0 text-gray-900 shadow-2xl backdrop:bg-gray-900/60 backdrop:backdrop-blur-sm"]) }}>
    <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4">
        <h2 id="{{ $id }}-title" class="text-xl font-semibold tracking-tight">{{ $title }}</h2>
        <button type="button" data-modal-close aria-label="{{ $closeLabel }}" class="rounded-md p-1 text-gray-400 hover:text-gray-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600">
            <svg class="size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke-linecap="round" /></svg>
        </button>
    </div>
    <div class="max-h-[70vh] overflow-y-auto px-6 py-5">
        {{ $slot }}
    </div>
    @isset($footer)
        <div class="flex items-center justify-end gap-3 border-t border-gray-100 px-6 py-4">
            {{ $footer }}
        </div>
    @endisset
    <x-laranail-authkit-preset::behaviors />
</dialog>
