<x-laranail-authkit-preset::dashboard-layout title="Set up an authenticator">
    <x-laranail-authkit-preset::two-factor-setup
        :qr-code-svg="$qrCodeSvg"
        :secret="$secret"
        :action="route(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::routeNameForCurrentRoute('user-two-factor.confirm'))"
        :cancel-url="route(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::routeNameForCurrentRoute('user-two-factor.index'))" />
</x-laranail-authkit-preset::dashboard-layout>
