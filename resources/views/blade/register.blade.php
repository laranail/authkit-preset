@inject('registrationPolicy', \Simtabi\Laranail\AuthKit\Contracts\RegistrationPolicyInterface::class)

<x-laranail-authkit-preset::layout title="Register">
    <div class="text-center mb-8">
        <h2 class="text-2xl font-bold tracking-tight text-gray-900">{{ __('laranail/authkit-preset::messages.register.title') }}</h2>
        <p class="mt-2 text-sm text-gray-600">
            {{ __('laranail/authkit-preset::messages.register.have_account') }}
            @if (\Simtabi\Laranail\AuthKit\Preset\Features::enabled(\Simtabi\Laranail\AuthKit\Preset\Features::login()))
                <a href="{{ route(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::routeNameForCurrentRoute('login')) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">
                    {{ __('laranail/authkit-preset::messages.register.sign_in') }}
                </a>
            @endif
        </p>
    </div>

    <x-laranail-authkit-preset::social-buttons />

    {{--
        AuthKit's registration policy decides, not only Fortify's feature list: with the form closed
        every submission is refused, so the page says so instead. Provider sign-up has its own
        setting, so the buttons above stay.
    --}}
    @if (! $registrationPolicy->allows(\Simtabi\Laranail\AuthKit\Enums\RegistrationPath::Password))
        <p class="text-center text-sm text-gray-600" role="status">{{ __('laranail/authkit-preset::messages.registration_closed') }}</p>
    @else
    <form method="POST" action="{{ route(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::routeNameForCurrentRoute('register.store')) }}" class="space-y-6">
        @csrf

        <div>
            <x-laranail-authkit-preset::label for="name" value="{{ \Simtabi\Laranail\AuthKit\Support\AuthKit::registrationRequiresName() ? __('laranail/authkit-preset::messages.register.name') : __('laranail/authkit-preset::messages.register.name_optional') }}" />
            <div class="mt-2">
                <x-laranail-authkit-preset::input
                    id="name"
                    name="name"
                    type="text"
                    :value="old('name')"
                    autofocus
                    autocomplete="name"
                    placeholder="John Doe"
                    :error="$errors->has('name')"
                />
            </div>
            <x-laranail-authkit-preset::input-error :message="$errors->first('name')" />
        </div>

        <div>
            <x-laranail-authkit-preset::label for="email" value="{{ __('laranail/authkit-preset::messages.register.email') }}" />
            <div class="mt-2">
                <x-laranail-authkit-preset::input
                    id="email"
                    name="email"
                    type="email"
                    :value="old('email')"
                    autocomplete="email"
                    placeholder="you@example.com"
                    :error="$errors->has('email')"
                />
            </div>
            <x-laranail-authkit-preset::input-error :message="$errors->first('email')" />
        </div>

        <div>
            <x-laranail-authkit-preset::label for="password" value="{{ __('laranail/authkit-preset::messages.register.password') }}" />
            <div class="mt-2">
                <x-laranail-authkit-preset::input
                    id="password"
                    name="password"
                    type="password"
                    autocomplete="new-password"
                    placeholder="{{ __('laranail/authkit-preset::messages.register.password') }}"
                    aria-describedby="password-hint"
                    :error="$errors->has('password')"
                />
            </div>
            <x-laranail-authkit-preset::password-hint />
            <x-laranail-authkit-preset::input-error :message="$errors->first('password')" />
        </div>

        {{-- Asked only while AuthKit requires it: asking twice and accepting once checks nothing. --}}
        @if (\Simtabi\Laranail\AuthKit\Support\AuthKit::registrationConfirmsPassword())
            <div>
                <x-laranail-authkit-preset::label for="password_confirmation" value="{{ __('laranail/authkit-preset::messages.register.confirm_password') }}" />
                <div class="mt-2">
                    <x-laranail-authkit-preset::input
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        autocomplete="new-password"
                        placeholder="Re-enter your password"
                        :error="$errors->has('password_confirmation')"
                    />
                </div>
                <x-laranail-authkit-preset::input-error :message="$errors->first('password_confirmation')" />
            </div>
        @endif

        <x-laranail-authkit-preset::signup-fields />

        @if (\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::captchaEnabled())
            <x-captcha size="flexible" />
            <x-laranail-authkit-preset::input-error :message="$errors->first('captcha')" />
        @endif

        <div>
            <button
                type="submit"
                class="flex w-full justify-center rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"
            >
                {{ __('laranail/authkit-preset::messages.register.submit') }}
            </button>
        </div>
    </form>
    @endif
</x-laranail-authkit-preset::layout>
