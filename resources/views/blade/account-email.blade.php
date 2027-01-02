@use(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset)

<x-laranail-authkit-preset::dashboard-layout :title="__('laranail/authkit-preset::messages.account_area.email')">
    <div class="mx-auto max-w-2xl px-4 py-12">
        <div class="space-y-6 rounded-lg bg-white p-8">
            @php($profileErrors = $errors->getBag('updateProfileInformation'))
            <h1 class="text-2xl font-bold tracking-tight">{{ __('laranail/authkit-preset::messages.account_area.email') }}</h1>
            <p class="text-sm text-gray-600">{{ __('laranail/authkit-preset::messages.account_area.email_current', ['email' => $user->email]) }}</p>

            @if (session('status'))
                <p role="status" class="text-sm text-green-700">
                    {{ match (session('status')) {
                        'email-change-sent' => __('laranail/authkit-preset::messages.email_change.sent'),
                        'email-change-cancelled' => __('laranail/authkit-preset::messages.email_change.cancelled'),
                        'email-changed' => __('laranail/authkit-preset::messages.email_change.changed'),
                        default => session('status'),
                    } }}
                </p>
            @endif
            @foreach ($errors->getBag('emailChange')->all() as $error)
                <p role="alert" class="text-sm text-red-600">{{ $error }}</p>
            @endforeach

            <form method="POST" action="{{ route(AuthPreset::routeNameForCurrentRoute('account-area.email.update')) }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div data-authkit-field>
                    <x-laranail-authkit-preset::label for="email" :value="__('laranail/authkit-preset::messages.account_area.email_new')" />
                    <div class="mt-2">
                        <x-laranail-authkit-preset::input id="email" name="email" type="email" :value="old('email')" autocomplete="email" :error="$profileErrors->has('email')" />
                    </div>
                    <x-laranail-authkit-preset::input-error :message="$profileErrors->first('email')" />
                    <p class="mt-2 text-sm text-gray-600">{{ __('laranail/authkit-preset::messages.email_change.help') }}</p>
                </div>
                <button type="submit" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">{{ __('laranail/authkit-preset::messages.profile.submit') }}</button>
            </form>

            @if ($pendingEmailChange)
                <section class="space-y-3 border-t border-gray-200 pt-6">
                    <p role="status" class="text-sm text-gray-700">{{ __('laranail/authkit-preset::messages.email_change.pending', ['email' => $pendingEmailChange['email']]) }}</p>
                    <p class="text-sm text-gray-600">{{ __('laranail/authkit-preset::messages.email_change.expires', ['time' => date('Y-m-d H:i T', $pendingEmailChange['expires_at'])]) }}</p>
                    <form method="POST" action="{{ route(AuthPreset::routeNameForCurrentRoute('account-area.email.resend')) }}">
                        @csrf
                        <button class="text-sm font-semibold text-indigo-600">{{ __('laranail/authkit-preset::messages.email_change.resend') }}</button>
                    </form>
                    <form method="POST" action="{{ route(AuthPreset::routeNameForCurrentRoute('account-area.email.cancel')) }}">
                        @csrf
                        @method('DELETE')
                        <button class="text-sm font-semibold text-red-600">{{ __('laranail/authkit-preset::messages.email_change.cancel') }}</button>
                    </form>
                </section>
            @endif
        </div>
    </div>
</x-laranail-authkit-preset::dashboard-layout>
