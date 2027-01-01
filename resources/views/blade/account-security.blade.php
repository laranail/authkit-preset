@use(\Illuminate\Support\Facades\Route)
@use(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset)

<x-laranail-authkit-preset::dashboard-layout :title="__('laranail/authkit-preset::messages.account_area.security')">
    <div class="mx-auto max-w-2xl px-4 py-12">
        <div class="space-y-6 rounded-lg bg-white p-8">
            <h1 class="text-2xl font-bold tracking-tight">{{ __('laranail/authkit-preset::messages.account_area.security') }}</h1>
            <ul class="divide-y divide-gray-200">
                @foreach (['two-factor' => 'two_factor', 'passkeys' => 'passkeys', 'sessions' => 'sessions', 'questions' => 'security_questions'] as $page => $label)
                    @if (Route::has(AuthPreset::routeNameForCurrentRoute('account-area.security.' . $page)))
                        <li class="py-3">
                            <a class="text-sm font-semibold text-indigo-600" href="{{ route(AuthPreset::routeNameForCurrentRoute('account-area.security.' . $page)) }}">{{ __('laranail/authkit-preset::messages.account_area.' . $label) }}</a>
                        </li>
                    @endif
                @endforeach
            </ul>
        </div>
    </div>
</x-laranail-authkit-preset::dashboard-layout>
