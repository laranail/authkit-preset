@use(\Simtabi\Laranail\AuthKit\Preset\Features)
@use(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset)

{{--
    The browser is still signed in, but AuthKit has locked it: idle for too long, or locked from the
    menu. The password unlocks it, or an emailed code for an account with no password of its own.
    The guest layout, not the dashboard's: every page the menu links to would only lead back here.
--}}
<x-laranail-authkit-preset::layout title="Locked">
    <div class="mb-8 text-center">
        <h2 class="text-2xl font-bold tracking-tight text-gray-900">{{ __('laranail/authkit-preset::messages.session_lock.title') }}</h2>
        <p class="mt-2 text-sm text-gray-600">{{ __('laranail/authkit-preset::messages.session_lock.intro') }}</p>
    </div>

    <form method="POST" action="{{ route(AuthPreset::routeNameForCurrentRoute('user-lock.unlock')) }}" class="space-y-4">
        @csrf
        <x-laranail-authkit-preset::label for="password" value="{{ __('laranail/authkit-preset::messages.session_lock.password') }}" />
        <x-laranail-authkit-preset::input
            id="password"
            name="password"
            type="password"
            autocomplete="current-password"
            autofocus
            required
            :error="$errors->has('password')"
        />
        <x-laranail-authkit-preset::input-error :message="$errors->first('password')" />
        <button type="submit" class="w-full rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
            {{ __('laranail/authkit-preset::messages.session_lock.submit') }}
        </button>
    </form>

    {{-- The code field shows once a code is on its way, or when the last one was refused. --}}
    <div class="mt-8 border-t border-gray-200 pt-6">
        <h3 class="text-sm font-semibold text-gray-900">{{ __('laranail/authkit-preset::messages.session_lock.code_title') }}</h3>
        <p class="mt-1 text-sm text-gray-600">{{ __('laranail/authkit-preset::messages.session_lock.code_intro') }}</p>

        @if (session('status') === 'confirm-code-sent')
            <p class="mt-2 text-sm text-green-700" role="status">
                {{ __('laranail/authkit-preset::messages.session_lock.code_sent', ['destination' => session('destination_hint')]) }}
            </p>
        @endif

        <form method="POST" action="{{ route(AuthPreset::routeNameForCurrentRoute('user-lock.code')) }}" class="mt-4">
            @csrf
            <button type="submit" class="rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
                {{ __('laranail/authkit-preset::messages.session_lock.send_code') }}
            </button>
        </form>

        @if (session('status') === 'confirm-code-sent' || $errors->has('code'))
            <form method="POST" action="{{ route(AuthPreset::routeNameForCurrentRoute('user-lock.code.unlock')) }}" class="mt-4 space-y-4">
                @csrf
                <x-laranail-authkit-preset::label for="code" value="{{ __('laranail/authkit-preset::messages.session_lock.code') }}" />
                <x-laranail-authkit-preset::input
                    id="code"
                    name="code"
                    type="text"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    required
                    :error="$errors->has('code')"
                />
                <x-laranail-authkit-preset::input-error :message="$errors->first('code')" />
                <button type="submit" class="rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
                    {{ __('laranail/authkit-preset::messages.session_lock.submit_code') }}
                </button>
            </form>
        @endif
    </div>

    @if (Features::enabled(Features::logout()))
        <form method="POST" action="{{ route(AuthPreset::routeNameForCurrentRoute('logout')) }}" class="mt-8 text-center">
            @csrf
            <button type="submit" class="text-sm font-semibold text-gray-600 hover:text-gray-900">
                {{ __('laranail/authkit-preset::messages.session_lock.sign_out') }}
            </button>
        </form>
    @endif
</x-laranail-authkit-preset::layout>
