<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use Illuminate\View\View;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\Eloquent\Model;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Contracts\LogoutUserInterface;
use Simtabi\Laranail\AuthKit\Contracts\BrowserSessionsInterface;
use Simtabi\Laranail\AuthKit\Contracts\ListBrowserSessionsInterface;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Concerns\ResolvesAuthenticatedUser;

/**
 * The devices page: the browsers signed in to this account, and signing out one of them or a chosen
 * few. AuthKit's `BrowserSessionsInterface` does the work, as for its `DELETE /user/sessions`.
 *
 * A session is named by its handle, an HMAC of its id, so the id itself, which would let anyone
 * holding it ride that session, never reaches the page. This browser is listed but cannot be
 * picked; signing out of it is the logout button.
 */
final class BrowserSessionsController
{
    use ResolvesAuthenticatedUser;

    public function __construct(private BrowserSessionsInterface $sessions) {}

    public function index(Request $request, ListBrowserSessionsInterface $list): View
    {
        return view(AuthPreset::view('browser-sessions'), [
            // Said, rather than an empty list that reads as "no other devices".
            'supported' => $this->sessions->isSupported(),
            'sessions'  => $list->execute($this->authenticatedUser($request, AuthPreset::guardForCurrentRoute()), $request->session()->getId()),
        ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'handles'   => ['required', 'array', 'min:1', 'max:50'],
            'handles.*' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/'],
        ]);

        $user = $this->authenticatedUserModel($request, AuthPreset::guardForCurrentRoute());
        $signedOut = $this->sessions->deleteFor($user, array_values($input['handles']), $request->session()->getId());

        if ($signedOut > 0) {
            $this->forgetRememberedBrowsers($user);
        }

        return back()->with(['status' => 'devices-signed-out', 'signed_out' => $signedOut]);
    }

    public function destroyOthers(Request $request): RedirectResponse
    {
        $user = $this->authenticatedUserModel($request, AuthPreset::guardForCurrentRoute());
        $signedOut = $this->sessions->deleteOthersFor($user, $request->session()->getId());

        // Also when no row went: a remembered browser can have no session row left at all.
        $this->forgetRememberedBrowsers($user);

        return back()->with(['status' => 'devices-signed-out', 'signed_out' => $signedOut]);
    }

    public function destroyAll(Request $request, LogoutUserInterface $logout): RedirectResponse
    {
        $guard = AuthPreset::guardForCurrentRoute();
        $user = $this->authenticatedUserModel($request, $guard);

        $this->sessions->deleteOthersFor($user, $request->session()->getId());
        $this->forgetRememberedBrowsers($user);
        $logout->execute(guard: $guard);

        return redirect()->to(AuthKit::afterLogoutRedirect());
    }

    /**
     * A deleted row alone does not sign a remembered browser out: its remember-me cookie signs it
     * straight back in. Cycling the token ends that, as AuthKit's API does. This browser keeps
     * its session, and asks for the password again only once that session ends.
     */
    private function forgetRememberedBrowsers(Authenticatable&Model $user): void
    {
        if ($user->getRememberTokenName() !== '') {
            $user->setRememberToken(Str::random(60));
            $user->save();
        }
    }
}
