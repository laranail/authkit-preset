{{-- The application's own sign-up questions, declared with AuthKit::configure()->signup(). --}}
@props(['fields' => null])

@foreach ($fields ?? app(\Simtabi\Laranail\AuthKit\Support\Signup::class)->fields() as $field)
    <div data-authkit-field>
        @if ($field->type === 'checkbox')
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="{{ $field->name }}" value="1" @checked(old($field->name)) class="mt-0.5 rounded border-gray-300">
                <span>{{ __($field->label) }}</span>
            </label>
        @else
            <x-laranail-authkit-preset::label for="{{ $field->name }}" value="{{ __($field->label) }}" />
            <div class="mt-2">
                <x-laranail-authkit-preset::input :id="$field->name" :name="$field->name" :type="$field->type" :value="old($field->name)" :error="$errors->has($field->name)" />
            </div>
        @endif
        <x-laranail-authkit-preset::input-error :message="$errors->first($field->name)" />
    </div>
@endforeach
