{{-- A notice: info, warning, danger or success. The text is the slot, so it can carry a link. --}}
@props(['type' => 'warning'])
@php
    $tones = [
        'info'    => 'border-blue-200 bg-blue-50 text-blue-900',
        'warning' => 'border-amber-200 bg-amber-50 text-gray-800',
        'danger'  => 'border-red-200 bg-red-50 text-red-900',
        'success' => 'border-green-200 bg-green-50 text-green-900',
    ];
    $icons = ['info' => 'text-blue-600', 'warning' => 'text-orange-500', 'danger' => 'text-red-600', 'success' => 'text-green-600'];

    if (! isset($tones[$type])) {
        throw new InvalidArgumentException("Unknown alert type [{$type}]. Use info, warning, danger or success.");
    }
@endphp
<div role="{{ in_array($type, ['danger', 'warning'], true) ? 'alert' : 'status' }}" {{ $attributes->merge(['class' => "flex gap-3 rounded-lg border px-4 py-3 text-sm {$tones[$type]}"]) }}>
    <svg class="mt-0.5 size-5 shrink-0 {{ $icons[$type] }}" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="10" cy="10" r="8" /><path d="M10 6v5M10 13.5v.01" stroke-linecap="round" /></svg>
    <div class="min-w-0 flex-1">{{ $slot }}</div>
</div>
