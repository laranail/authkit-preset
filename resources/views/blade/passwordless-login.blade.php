<x-laranail-authkit-preset::layout :title="__('laranail/authkit-preset::messages.passwordless.title')">
    <div class="text-center mb-8">
        <h2 class="text-2xl font-bold tracking-tight text-gray-900">{{ __('laranail/authkit-preset::messages.passwordless.title') }}</h2>
    </div>

    <form method="POST" action="{{ route(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::routeNameForCurrentRoute('login.code.send')) }}" class="space-y-6">
        @csrf

        @php($field = \Simtabi\Laranail\AuthKit\Support\AuthKit::loginField())
        <div>
            <x-laranail-authkit-preset::label for="{{ $field }}" value="{{ __('laranail/authkit-preset::messages.login.' . (\Simtabi\Laranail\AuthKit\Support\AuthKit::loginIsEmailOnly() ? 'email' : 'identifier')) }}" />
            <div class="mt-2">
                <x-laranail-authkit-preset::input id="{{ $field }}" name="{{ $field }}" :value="old($field)" autofocus autocomplete="username" :error="$errors->has($field)" />
            </div>
            <x-laranail-authkit-preset::input-error :message="$errors->first($field)" />
        </div>

        @if (\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::captchaEnabled())
            <x-captcha size="flexible" />
            <x-laranail-authkit-preset::input-error :message="$errors->first('captcha')" />
        @endif

        <button type="submit" class="flex w-full justify-center rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
            {{ __('laranail/authkit-preset::messages.passwordless.send') }}
        </button>
    </form>

    <p class="mt-6 text-center text-sm">
        <a href="{{ route(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::routeNameForCurrentRoute('login')) }}" class="font-semibold text-indigo-600">{{ __('laranail/authkit-preset::messages.passwordless.use_password') }}</a>
    </p>
</x-laranail-authkit-preset::layout>
