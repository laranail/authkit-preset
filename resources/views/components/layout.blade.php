@props([
    'title' => 'Auth',
    'bodyClass' => 'bg-gray-50 font-sans text-gray-900 antialiased',
    'mainClass' => 'flex min-h-screen items-center justify-center p-4',
    'contentClass' => 'w-full max-w-md',
    'cardClass' => 'rounded-xl bg-white px-8 py-10 ring-1 ring-gray-950/5',
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php($brand = \Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::branding())
    <title>{{ $brand['name'] }} - {{ $title }}</title>
    @if ($brand['favicon_url'])
        <link rel="icon" href="{{ $brand['favicon_url'] }}">
    @endif
    <!-- Styles / Scripts -->
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    @endif
    @if (file_exists(public_path('vendor/laranail/otp/css/otp.css')))
        <link rel="stylesheet" href="{{ asset('vendor/laranail/otp/css/otp.css') }}">
    @endif
    @if (file_exists(public_path('vendor/laranail/otp/js/otp.js')))
        <script src="{{ asset('vendor/laranail/otp/js/otp.js') }}" defer></script>
    @endif
    @if ($brand['primary_color'])
        {{-- Tailwind 4 colours are CSS variables, so this recolours every indigo class at once. Both values are checked hex. --}}
        <style>:root { --color-indigo-600: {{ $brand['primary_color'] }}; --color-indigo-500: {{ $brand['hover_color'] }}; }</style>
    @endif
</head>
<body class="{{ $bodyClass }}">
<main class="{{ $mainClass }}">
    <div class="{{ $contentClass }}">
        @if ($brand['logo_url'])
            <div class="mb-6 flex justify-center">
                <img src="{{ $brand['logo_url'] }}" alt="{{ $brand['name'] }}" class="h-10 w-auto">
            </div>
        @endif
        <div class="{{ $cardClass }}">
            {{ $slot }}
        </div>
    </div>
</main>
</body>
</html>
