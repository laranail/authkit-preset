@use(\Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset)

<x-laranail-authkit-preset::dashboard-layout :title="__('laranail/authkit-preset::messages.account_area.security_questions')">
    <div class="mx-auto max-w-2xl px-4 py-12">
        <div class="space-y-6 rounded-lg bg-white p-8">
            <h1 class="text-2xl font-bold tracking-tight">{{ __('laranail/authkit-preset::messages.account_area.security_questions') }}</h1>
            <p class="text-sm text-gray-600">{{ __('laranail/authkit-preset::messages.account_area.security_questions_help', ['count' => $required]) }}</p>

            @if (session('status') === 'security-questions-saved')
                <p role="status" class="text-sm text-green-700">{{ __('laranail/authkit-preset::messages.account_area.security_questions_saved') }}</p>
            @endif
            @foreach ($errors->getBag('securityQuestions')->all() as $error)
                <p role="alert" class="text-sm text-red-600">{{ $error }}</p>
            @endforeach

            <form method="POST" action="{{ route(AuthPreset::routeNameForCurrentRoute('account-area.security.questions.update')) }}" class="space-y-6">
                @csrf
                @method('PUT')

                @for ($row = 0; $row < $required; $row++)
                    <div class="space-y-2" data-authkit-field>
                        <x-laranail-authkit-preset::label :for="'question_' . $row" :value="__('laranail/authkit-preset::messages.account_area.question', ['number' => $row + 1])" />
                        <select id="question_{{ $row }}" name="questions[{{ $row }}]" required class="block w-full rounded-md border border-gray-300 px-3 py-2 text-sm">
                            <option value="">{{ __('laranail/authkit-preset::messages.account_area.question_choose') }}</option>
                            @foreach ($questions as $key => $text)
                                <option value="{{ $key }}" @selected(old('questions.' . $row, $answered[$row] ?? null) === $key)>{{ $text }}</option>
                            @endforeach
                        </select>
                        <x-laranail-authkit-preset::label :for="'answer_' . $row" :value="__('laranail/authkit-preset::messages.account_area.answer', ['number' => $row + 1])" />
                        <x-laranail-authkit-preset::input :id="'answer_' . $row" :name="'answers[' . $row . ']'" type="text" autocomplete="off" required />
                    </div>
                @endfor

                <button type="submit" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">{{ __('laranail/authkit-preset::messages.profile.submit') }}</button>
            </form>
        </div>
    </div>
</x-laranail-authkit-preset::dashboard-layout>
