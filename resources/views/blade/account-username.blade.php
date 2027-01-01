@use(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset)

<x-laranail-authkit-preset::dashboard-layout :title="__('laranail/authkit-preset::messages.account_area.username')">
    <div class="mx-auto max-w-2xl px-4 py-12">
        <div class="space-y-6 rounded-lg bg-white p-8">
            @php($profileErrors = $errors->getBag('updateProfileInformation'))
            <h1 class="text-2xl font-bold tracking-tight">{{ __('laranail/authkit-preset::messages.account_area.username') }}</h1>

            @if (session('status') === 'username-saved')
                <p role="status" class="text-sm text-green-700">{{ __('laranail/authkit-preset::messages.account_area.username_saved') }}</p>
            @endif

            <form method="POST" action="{{ route(AuthPreset::routeNameForCurrentRoute('account-area.username.update')) }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div data-authkit-field>
                    <x-laranail-authkit-preset::label for="username" :value="__('laranail/authkit-preset::messages.account_area.username')" />
                    <div class="mt-2">
                        <x-laranail-authkit-preset::input id="username" name="username" type="text" :value="old('username', data_get($user, 'username'))" autocomplete="username" autocapitalize="none" spellcheck="false" :error="$profileErrors->has('username')" />
                    </div>
                    <x-laranail-authkit-preset::input-error :message="$profileErrors->first('username')" />
                </div>
                <button type="submit" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">{{ __('laranail/authkit-preset::messages.profile.submit') }}</button>
            </form>
        </div>
    </div>
</x-laranail-authkit-preset::dashboard-layout>
