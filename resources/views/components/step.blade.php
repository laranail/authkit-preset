{{-- One numbered step: a round marker and its content. --}}
@props(['number'])
<li {{ $attributes->merge(['class' => 'flex gap-4']) }}>
    <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-sm font-medium text-gray-700" aria-hidden="true">{{ $number }}</span>
    <div class="min-w-0 flex-1 pt-1 text-gray-700">{{ $slot }}</div>
</li>
