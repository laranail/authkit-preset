@props(['id' => 'password-hint'])

{{-- What the password must be, read from the policy AuthKit validates it against. --}}
@php($rules = \Simtabi\Laranail\AuthKit\Support\AuthKit::passwordRequirements())
<ul id="{{ $id }}" class="mt-2 space-y-1 text-xs text-gray-600">
    <li>{{ __('laranail/authkit-preset::messages.password_hint.length', ['min' => $rules['min_length']]) }}</li>
    @if ($rules['mixed_case'])
        <li>{{ __('laranail/authkit-preset::messages.password_hint.mixed_case') }}</li>
    @elseif ($rules['letters'])
        <li>{{ __('laranail/authkit-preset::messages.password_hint.letters') }}</li>
    @endif
    @if ($rules['numbers'])
        <li>{{ __('laranail/authkit-preset::messages.password_hint.numbers') }}</li>
    @endif
    @if ($rules['symbols'])
        <li>{{ __('laranail/authkit-preset::messages.password_hint.symbols') }}</li>
    @endif
    @if ($rules['checks_breached'])
        <li>{{ __('laranail/authkit-preset::messages.password_hint.breached') }}</li>
    @endif
</ul>
