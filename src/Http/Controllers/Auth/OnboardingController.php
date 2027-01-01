<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Simtabi\Laranail\AuthKit\Support\Onboarding;
use Simtabi\Laranail\AuthKit\Support\SignupField;
use Simtabi\Laranail\AuthKit\Support\OnboardingStep;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

/** The form for an onboarding step that has fields. A step with its own page never comes here. */
class OnboardingController
{
    public function __construct(private readonly Onboarding $onboarding) {}

    public function show(string $step): View
    {
        return view(AuthPreset::view('onboarding'), ['step' => $this->step($step)]);
    }

    public function store(Request $request, string $step): RedirectResponse
    {
        $current = $this->step($step);
        $user = $request->user();

        abort_if($user === null, 403);

        // Only the step's declared fields reach its save(); anything else posted is dropped.
        $data = $request->validate(array_map(static fn (SignupField $field): array => $field->rules, $current->fields()));

        $current->store($user, $data);

        $next = $this->onboarding->pending($user);

        if ($next === null) {
            return redirect()->intended(AuthPreset::redirectFor('after_login', 'dashboard') ?? '/dashboard');
        }

        return redirect()->to($next->pageUrl() ?? route(AuthPreset::routeNameForCurrentRoute('onboarding.show'), ['step' => $next->name]));
    }

    private function step(string $name): OnboardingStep
    {
        $step = $this->onboarding->find($name);

        abort_if($step === null || $step->fields() === [], 404);

        return $step;
    }
}
