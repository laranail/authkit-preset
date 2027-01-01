<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\AuthKit\Support\AccountData;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Contracts\DeleteUserInterface;

/** A person's own data, and closing their account. Both sit behind a fresh password confirmation. */
class AccountController
{
    public function show(): View
    {
        return view(AuthPreset::view('account'));
    }

    public function export(Request $request, AccountData $data): StreamedResponse
    {
        $account = $data->for($this->user($request));

        return response()->streamDownload(
            static function () use ($account): void {
                echo json_encode($account, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            },
            'account-data.json',
            ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store, private'],
        );
    }

    public function destroy(Request $request, DeleteUserInterface $delete, Factory $auth): RedirectResponse
    {
        $request->validate(['password' => ['required', 'string']]);

        $delete->execute($this->user($request), $request->string('password')->toString());

        // Not logout(): that saves a new remember token, which would write the deleted row back.
        $auth->guard(AuthPreset::guardForCurrentRoute())->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route(AuthPreset::routeNameForCurrentRoute('login'))
            ->with('status', __('laranail/authkit-preset::messages.account.closed'));
    }

    private function user(Request $request): Model&Authenticatable
    {
        $user = $request->user();

        abort_unless($user instanceof Model && $user instanceof Authenticatable, 403);

        return $user;
    }
}
