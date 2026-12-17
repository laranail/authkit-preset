{{--
    A key a person types into another app, with a button that copies it. The key is shown whole, in
    groups, and the button copies it without the spaces. Select-and-copy still works without JavaScript.
--}}
@props(['value', 'groupSize' => 0, 'copyLabel' => 'Copy key', 'copiedLabel' => 'Copied'])
<div {{ $attributes->merge(['class' => 'flex items-center gap-2']) }}>
    <code class="break-all font-mono text-sm tracking-wide text-gray-900" data-secret-key>{{ $groupSize > 0 ? trim(chunk_split((string) $value, (int) $groupSize, ' ')) : $value }}</code>
    <button type="button" data-copy="{{ $value }}" data-copied="{{ $copiedLabel }}" aria-label="{{ $copyLabel }}" title="{{ $copyLabel }}" class="shrink-0 rounded-md p-1 text-gray-500 hover:text-gray-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600">
        <svg class="size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="7" y="7" width="9" height="9" rx="1.5" /><path d="M4 13V5.5A1.5 1.5 0 0 1 5.5 4H13" stroke-linecap="round" /></svg>
    </button>
    <span class="sr-only" role="status" data-copy-note></span>
    <x-laranail-authkit-preset::behaviors />
</div>
