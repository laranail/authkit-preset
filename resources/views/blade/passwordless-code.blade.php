<x-laranail-authkit-preset::layout :title="__('laranail/authkit-preset::messages.passwordless.title')">
    <h1 class="text-2xl font-bold tracking-tight">{{ __('laranail/authkit-preset::messages.passwordless.title') }}</h1>
    <p class="mt-2 text-sm text-gray-600" role="status">{{ __('laranail/authkit-preset::messages.passwordless.sent') }}</p>

    <form method="POST" action="{{ route(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::routeNameForCurrentRoute('login.code.check')) }}" class="mt-6 space-y-4">
        @csrf
        <label for="code" class="block text-sm font-medium">{{ __('laranail/authkit-preset::messages.passwordless.code') }}</label>
        <input id="code" name="code" required autofocus autocomplete="one-time-code" inputmode="numeric" maxlength="12" class="block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900" />
        <x-laranail-authkit-preset::input-error :message="$errors->first('code')" />
        <button class="w-full rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white">{{ __('laranail/authkit-preset::messages.passwordless.submit') }}</button>
    </form>

    <p class="mt-6 text-center text-sm">
        <a href="{{ route(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::routeNameForCurrentRoute('login.code')) }}" class="font-semibold text-indigo-600">{{ __('laranail/authkit-preset::messages.passwordless.again') }}</a>
    </p>
</x-laranail-authkit-preset::layout>
