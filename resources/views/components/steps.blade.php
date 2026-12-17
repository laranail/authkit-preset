{{-- A numbered list of steps. Put <x-laranail-authkit-preset::step :number="1"> inside it. --}}
<ol {{ $attributes->merge(['class' => 'space-y-6']) }}>{{ $slot }}</ol>
