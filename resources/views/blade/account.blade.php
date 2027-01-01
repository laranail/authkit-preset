@php($route = fn (string $name) => route(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::routeNameForCurrentRoute($name)))
<x-laranail-authkit-preset::layout :title="__('laranail/authkit-preset::messages.account.title')">
    <div class="text-center mb-8">
        <h2 class="text-2xl font-bold tracking-tight text-gray-900">{{ __('laranail/authkit-preset::messages.account.title') }}</h2>
    </div>

    <section class="space-y-3">
        <h3 class="text-sm font-semibold text-gray-900">{{ __('laranail/authkit-preset::messages.account.export_title') }}</h3>
        <p class="text-sm text-gray-600">{{ __('laranail/authkit-preset::messages.account.export_help') }}</p>
        {{-- A download, so the script leaves this form to the browser. --}}
        <form method="POST" action="{{ $route('account.export') }}" data-authkit-ajax="off">
            @csrf
            <button type="submit" class="rounded-md border border-gray-300 px-3 py-2 text-sm font-semibold text-gray-900 hover:bg-gray-50">
                {{ __('laranail/authkit-preset::messages.account.export') }}
            </button>
        </form>
    </section>

    <section class="mt-8 space-y-3 border-t border-gray-200 pt-8">
        <h3 class="text-sm font-semibold text-red-700">{{ __('laranail/authkit-preset::messages.account.close_title') }}</h3>
        <p class="text-sm text-gray-600">{{ __('laranail/authkit-preset::messages.account.close_help') }}</p>
        <form method="POST" action="{{ $route('account.destroy') }}" class="space-y-3">
            @csrf
            @method('DELETE')
            <div data-authkit-field>
                <x-laranail-authkit-preset::label for="password" value="{{ __('laranail/authkit-preset::messages.account.password') }}" />
                <div class="mt-2">
                    <x-laranail-authkit-preset::input id="password" name="password" type="password" autocomplete="current-password" :error="$errors->has('password')" />
                </div>
                <x-laranail-authkit-preset::input-error :message="$errors->first('password')" />
            </div>
            <button type="submit" class="rounded-md bg-red-600 px-3 py-2 text-sm font-semibold text-white hover:bg-red-500">
                {{ __('laranail/authkit-preset::messages.account.close') }}
            </button>
        </form>
    </section>
</x-laranail-authkit-preset::layout>
