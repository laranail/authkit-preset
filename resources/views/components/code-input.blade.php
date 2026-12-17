{{--
    The six-digit code field every code page uses. It is laranail/otp's `field`, with the look and the engine
    the application chose (laranail.authkit-preset.code_input.*) and Tailwind spacing on the root. All behaviour
    and markup are otp's; pass `class` to restyle the block.
--}}
@props(['id' => 'code', 'name' => 'code', 'error' => null, 'label' => null, 'hint' => null, 'autosubmit' => false, 'variant' => null])
<x-laranail-otp::field
    :variant="$variant ?? \Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::codeInputVariant()"
    :groups="($variant ?? \Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::codeInputVariant()) === 'grouped' ? (\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::codeInputGroups() ?? 3) : null"
    :engine="\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::codeInputEngine()"
    :id="$id"
    :name="$name"
    :error="$error"
    :label="$label"
    :hint="$hint"
    :autosubmit="$autosubmit"
    {{ $attributes->merge(['class' => 'mt-2']) }}>
    {{ $slot }}
</x-laranail-otp::field>
