<x-laranail-authkit-preset::dashboard-layout title="Confirm password">
    <div class="py-12">
        <div class="mx-auto max-w-2xl px-4 sm:px-6 lg:px-8">
            <div class="overflow-hidden bg-white px-8 py-10 sm:rounded-lg">
                <h1 class="text-2xl font-bold tracking-tight text-gray-900">{{ __('laranail/authkit-preset::messages.password_confirmation.title') }}</h1>
                <p class="mt-2 text-sm text-gray-600">{{ __('laranail/authkit-preset::messages.password_confirmation.intro') }}</p>

                <form method="POST" action="{{ route('password.confirm.store') }}" class="mt-6 space-y-4">
                    @csrf
                    <x-laranail-authkit-preset::label for="password" value="{{ __('laranail/authkit-preset::messages.password_confirmation.password') }}" />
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
                    <button type="submit" class="rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
                        {{ __('laranail/authkit-preset::messages.password_confirmation.submit') }}
                    </button>
                </form>

                {{--
                    An emailed code confirms in place of the password: an account a provider created
                    has none of its own. The code field shows once a code is on its way, or when the
                    last one was refused, so the page does not ask for something nobody has sent.
                --}}
                <div class="mt-8 border-t border-gray-200 pt-6">
                    <h2 class="text-sm font-semibold text-gray-900">{{ __('laranail/authkit-preset::messages.password_confirmation.code_title') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('laranail/authkit-preset::messages.password_confirmation.code_intro') }}</p>

                    @if (session('status') === 'confirm-code-sent')
                        <p class="mt-2 text-sm text-green-700" role="status">
                            {{ __('laranail/authkit-preset::messages.password_confirmation.code_sent', ['destination' => session('destination_hint')]) }}
                        </p>
                    @endif

                    <form method="POST" action="{{ route('password.confirm.code') }}" class="mt-4">
                        @csrf
                        <button type="submit" class="rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
                            {{ __('laranail/authkit-preset::messages.password_confirmation.send_code') }}
                        </button>
                    </form>

                    @if (session('status') === 'confirm-code-sent' || $errors->has('code'))
                        <form method="POST" action="{{ route('password.confirm.code.store') }}" class="mt-4 space-y-4">
                            @csrf
                            <x-laranail-authkit-preset::label for="code" value="{{ __('laranail/authkit-preset::messages.password_confirmation.code') }}" />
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
                                {{ __('laranail/authkit-preset::messages.password_confirmation.submit_code') }}
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-laranail-authkit-preset::dashboard-layout>
