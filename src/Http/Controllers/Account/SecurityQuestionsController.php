<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Account;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Validation\ValidationException;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Contracts\SecurityQuestionsInterface;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Concerns\ResolvesAuthenticatedUser;

/**
 * Sets the account's security questions through AuthKit, behind a fresh password confirmation.
 *
 * Answers are never shown again, and never flashed back into the session after a refusal.
 */
final class SecurityQuestionsController
{
    use ResolvesAuthenticatedUser;

    public function edit(Request $request, SecurityQuestionsInterface $questions, Repository $config): View
    {
        $user = $this->authenticatedUser($request, AuthPreset::guardForCurrentRoute());

        return view(AuthPreset::view('account-security-questions'), [
            'questions' => $questions->questions(),
            'answered'  => $questions->answered($user),
            'required'  => max(1, (int) $config->get('laranail.authkit.security_questions.required', 3)),
        ]);
    }

    public function update(Request $request, SecurityQuestionsInterface $questions): RedirectResponse
    {
        $user = $this->authenticatedUser($request, AuthPreset::guardForCurrentRoute());
        $chosen = array_values((array) $request->input('questions', []));
        $given = array_values((array) $request->input('answers', []));
        $answers = [];

        foreach ($chosen as $row => $question) {
            if (is_string($question) && $question !== '' && is_string($given[$row] ?? null)) {
                $answers[$question] = $given[$row];
            }
        }

        $back = redirect()->route(AuthPreset::routeNameForCurrentRoute('account-area.security.questions'));

        try {
            $questions->set($user, $answers);
        } catch (ValidationException $exception) {
            return $back->withErrors($exception->errors(), 'securityQuestions')->withInput(['questions' => $chosen]);
        }

        return $back->with('status', 'security-questions-saved');
    }
}
