<x-laranail-authkit-preset::layout :title="__($step->label())">
    <div class="text-center mb-8">
        <h2 class="text-2xl font-bold tracking-tight text-gray-900">{{ __($step->label()) }}</h2>
    </div>

    <form method="POST" action="{{ route(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset::routeNameForCurrentRoute('onboarding.store'), ['step' => $step->name]) }}" class="space-y-6">
        @csrf

        <x-laranail-authkit-preset::signup-fields :fields="$step->fields()" />

        <button type="submit" class="flex w-full justify-center rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
            {{ __('laranail/authkit-preset::messages.onboarding.submit') }}
        </button>
    </form>
</x-laranail-authkit-preset::layout>
