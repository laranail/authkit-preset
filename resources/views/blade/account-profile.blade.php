@use(\Illuminate\Support\Facades\Route)
@use(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset)

<x-laranail-authkit-preset::dashboard-layout :title="__('laranail/authkit-preset::messages.account_area.profile')">
    <div class="mx-auto max-w-2xl px-4 py-12">
        <div class="space-y-6 rounded-lg bg-white p-8">
            @php($profileErrors = $errors->getBag('updateProfileInformation'))
            <h1 class="text-2xl font-bold tracking-tight">{{ __('laranail/authkit-preset::messages.account_area.profile') }}</h1>

            @if (session('status') === 'profile-saved')
                <p role="status" class="text-sm text-green-700">{{ __('laranail/authkit-preset::messages.email_change.saved') }}</p>
            @endif

            <form method="POST" action="{{ route(AuthPreset::routeNameForCurrentRoute('account-area.profile.update')) }}" class="space-y-4">
                @csrf
                @method('PUT')

                @foreach ($columns as $column)
                    <div data-authkit-field>
                        <x-laranail-authkit-preset::label :for="$column" :value="__('laranail/authkit-preset::messages.account_area.' . $column)" />
                        <div class="mt-2">
                            <x-laranail-authkit-preset::input
                                :id="$column"
                                :name="$column"
                                type="text"
                                :value="old($column, data_get($user, $column))"
                                :autocomplete="['name' => 'name', 'first_name' => 'given-name', 'last_name' => 'family-name'][$column]"
                                :error="$profileErrors->has($column)"
                            />
                        </div>
                        <x-laranail-authkit-preset::input-error :message="$profileErrors->first($column)" />
                    </div>
                @endforeach

                <button type="submit" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">{{ __('laranail/authkit-preset::messages.profile.submit') }}</button>
            </form>

            @if (Route::has(AuthPreset::routeNameForCurrentRoute('account-area.username')))
                <section class="space-y-2 border-t border-gray-200 pt-6">
                    <h2 class="text-sm font-semibold text-gray-900">{{ __('laranail/authkit-preset::messages.account_area.username') }}</h2>
                    <p class="text-sm text-gray-600">{{ data_get($user, 'username') ?: __('laranail/authkit-preset::messages.account_area.username_none') }}</p>
                    <a class="text-sm font-semibold text-indigo-600" href="{{ route(AuthPreset::routeNameForCurrentRoute('account-area.username')) }}">{{ __('laranail/authkit-preset::messages.account_area.username_change') }}</a>
                </section>
            @endif
        </div>
    </div>
</x-laranail-authkit-preset::dashboard-layout>
