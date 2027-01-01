@use(\Illuminate\Support\Str)
@use(\Illuminate\Support\Carbon)
@use(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset)

{{--
    The browsers signed in to this account. Each other browser can be signed out on its own, or
    several at once with the checkboxes, which belong to the "selected" form through their `form`
    attribute, so the page needs no script. This browser is listed but cannot be picked: signing
    out of it is the logout button.
--}}
<x-laranail-authkit-preset::dashboard-layout title="Devices">
    <div class="py-12">
        <div class="mx-auto max-w-2xl px-4 sm:px-6 lg:px-8">
            <div class="overflow-hidden bg-white px-8 py-10 sm:rounded-lg">
                <h1 class="text-2xl font-bold tracking-tight text-gray-900">{{ __('laranail/authkit-preset::messages.devices.title') }}</h1>
                <p class="mt-2 text-sm text-gray-600">{{ __('laranail/authkit-preset::messages.devices.intro') }}</p>

                @if (session('status') === 'devices-signed-out')
                    <p class="mt-4 text-sm text-green-700" role="status">
                        {{ trans_choice('laranail/authkit-preset::messages.devices.signed_out', (int) session('signed_out'), ['count' => (int) session('signed_out')]) }}
                    </p>
                @endif

                <x-laranail-authkit-preset::input-error :message="$errors->first('handles') ?: $errors->first('handles.*')" />

                @if (! $supported)
                    <p class="mt-6 text-sm text-gray-600" data-devices-unsupported>{{ __('laranail/authkit-preset::messages.devices.unsupported') }}</p>
                @else
                    <ul class="mt-6 divide-y divide-gray-200" data-devices-list>
                        @foreach ($sessions as $session)
                            <li class="flex items-center justify-between gap-4 py-4" @if ($session->is_current_device) data-current-device @endif>
                                <div class="flex min-w-0 items-start gap-3">
                                    @unless ($session->is_current_device)
                                        <input
                                            type="checkbox"
                                            name="handles[]"
                                            value="{{ $session->handle }}"
                                            form="devices-sign-out-selected"
                                            id="device-{{ $loop->index }}"
                                            class="mt-1 size-4 rounded border-gray-300 text-indigo-600"
                                            aria-label="{{ __('laranail/authkit-preset::messages.devices.select') }}"
                                        >
                                    @endunless
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-medium text-gray-900" title="{{ $session->user_agent }}">
                                            {{ Str::limit($session->user_agent ?: __('laranail/authkit-preset::messages.devices.unknown_browser'), 80) }}
                                        </p>
                                        <p class="text-sm text-gray-500">
                                            {{ $session->ip_address ?: __('laranail/authkit-preset::messages.devices.unknown_address') }}
                                            &middot;
                                            @if ($session->is_current_device)
                                                <span class="font-semibold text-green-700">{{ __('laranail/authkit-preset::messages.devices.this_device') }}</span>
                                            @else
                                                {{ __('laranail/authkit-preset::messages.devices.last_active', ['time' => Carbon::createFromTimestamp($session->last_activity)->diffForHumans()]) }}
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                @unless ($session->is_current_device)
                                    <form method="POST" action="{{ route(AuthPreset::routeNameForCurrentRoute('user-sessions.destroy')) }}">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="handles[]" value="{{ $session->handle }}">
                                        <button type="submit" class="rounded-md bg-white px-3 py-1.5 text-sm font-semibold text-gray-900 ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
                                            {{ __('laranail/authkit-preset::messages.devices.sign_out') }}
                                        </button>
                                    </form>
                                @endunless
                            </li>
                        @endforeach
                    </ul>

                    @if ($sessions->contains(fn (object $session): bool => ! $session->is_current_device))
                        <form id="devices-sign-out-selected" method="POST" action="{{ route(AuthPreset::routeNameForCurrentRoute('user-sessions.destroy')) }}" class="mt-6">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
                                {{ __('laranail/authkit-preset::messages.devices.sign_out_selected') }}
                            </button>
                        </form>
                    @else
                        <p class="mt-6 text-sm text-gray-600" data-devices-only-this>{{ __('laranail/authkit-preset::messages.devices.only_this') }}</p>
                    @endif

                    <div class="mt-8 flex flex-wrap gap-3 border-t border-gray-200 pt-6">
                        @foreach (['others' => 'sign_out_others', 'all' => 'sign_out_everywhere'] as $scope => $label)
                            <form method="POST" action="{{ route(AuthPreset::routeNameForCurrentRoute('user-sessions.'.$scope.'.destroy')) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
                                    {{ __('laranail/authkit-preset::messages.devices.'.$label) }}
                                </button>
                            </form>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-laranail-authkit-preset::dashboard-layout>
