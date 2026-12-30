{{--
    Authenticator setup as a modal: scan a QR code (or type the key), enter the first code, activate.

    <x-laranail-authkit-preset::two-factor-setup :qr-code-svg="$qrCodeSvg" :secret="$secret" :action="route(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::routeNameForCurrentRoute('user-two-factor.confirm'))" :cancel-url="route(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::routeNameForCurrentRoute('user-two-factor.index'))" />

    It composes the modal, steps, secret-key, code-input and alert components, so each can be reused on its
    own. `notice` is an optional warning shown above the buttons; say only what your application really does.
    `apps` is a list of [name => url] linked in step one.
--}}
@props([
    'qrCodeSvg',
    'secret',
    'action',
    'cancelUrl',
    'title' => 'Two-factor authentication',
    'notice' => null,
    'variant' => 'segmented',
    'apps' => [
        'Google Authenticator' => 'https://support.google.com/accounts/answer/1066447',
        'Duo Mobile' => 'https://guide.duo.com/third-party-accounts',
        'Authy' => 'https://authy.com/download/',
    ],
])
<x-laranail-authkit-preset::modal id="two-factor-setup" :title="$title" :open="true" :close-url="$cancelUrl" {{ $attributes }}>
    <div class="flex justify-center" role="img" aria-label="QR code for your authenticator app">{!! $qrCodeSvg !!}</div>

    <x-laranail-authkit-preset::steps class="mt-6">
        <x-laranail-authkit-preset::step :number="1">
            <p>
                Scan the QR code using any authentication app on your phone
                @if ($apps !== [])
                    (e.g. @foreach ($apps as $name => $url)<a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="text-blue-600 hover:underline">{{ $name }}</a>{{ $loop->last ? '' : ', ' }}@endforeach)
                @endif
                or enter the following code:
            </p>
            <x-laranail-authkit-preset::secret-key class="mt-4" :value="$secret" />
        </x-laranail-authkit-preset::step>

        <x-laranail-authkit-preset::step :number="2">
            <form id="two-factor-setup-form" method="POST" action="{{ $action }}" class="[&_.otp-label]:font-normal">
                @csrf
                <x-laranail-authkit-preset::code-input
                    id="code"
                    name="code"
                    :variant="$variant"
                    size="lg"
                    label="Enter the 6 figure confirmation code shown on the app:"
                    :error="$errors->first('code')"
                    autosubmit
                    class="!mt-0" />
            </form>
        </x-laranail-authkit-preset::step>
    </x-laranail-authkit-preset::steps>

    @if ($notice)
        <x-laranail-authkit-preset::alert type="warning" class="mt-6">{{ $notice }}</x-laranail-authkit-preset::alert>
    @endif

    <x-slot:footer>
        <a href="{{ $cancelUrl }}" class="rounded-md px-3 py-2 text-sm font-medium text-gray-700 hover:text-gray-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600">Cancel</a>
        <button type="submit" form="two-factor-setup-form" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600">Activate</button>
    </x-slot:footer>
</x-laranail-authkit-preset::modal>
