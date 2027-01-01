@use(\Illuminate\Support\Facades\Route)
@use(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset)

{{-- Only on the account area's own pages. A section whose feature is off has no route, so no link. --}}
@if (str_starts_with((string) request()->route()?->getName(), AuthPreset::routeNameForCurrentRoute('account-area.')))
    <nav class="w-full border-b border-gray-200 bg-white" aria-label="{{ __('laranail/authkit-preset::messages.account_area.nav') }}">
        <ul class="mx-auto flex max-w-2xl flex-wrap gap-6 px-4 py-3">
            @foreach (['profile', 'email', 'password', 'security', 'data'] as $section)
                @if (Route::has(AuthPreset::routeNameForCurrentRoute('account-area.' . $section)))
                    <li>
                        <a href="{{ route(AuthPreset::routeNameForCurrentRoute('account-area.' . $section)) }}"
                           @if (str_starts_with((string) request()->route()?->getName(), AuthPreset::routeNameForCurrentRoute('account-area.' . $section))) aria-current="page" @endif
                           class="text-sm font-medium text-gray-500 hover:text-gray-900 aria-[current=page]:text-indigo-600">{{ __('laranail/authkit-preset::messages.account_area.' . $section) }}</a>
                    </li>
                @endif
            @endforeach
        </ul>
    </nav>
@endif
