<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Support;

use InvalidArgumentException;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Contracts\Events\Dispatcher;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Simtabi\Laranail\AuthKit\Support\SessionStamp;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Simtabi\Laranail\AuthKit\Support\PasswordConfirmationStamp;
use Simtabi\Laranail\Impersonator\Core\Events\ImpersonationEnded;
use Simtabi\Laranail\Impersonator\Core\Events\ImpersonationStarted;

/**
 * Connects laranail/impersonator to the guard mounts: which guard may impersonate which, and what
 * the session holds for the impersonated guard while it lasts.
 */
final readonly class ImpersonationBridge
{
    public function __construct(
        private Config $config,
        private AuthFactory $auth,
    ) {}

    /** @return array{operator: string, target: string}|null */
    public function declared(): ?array
    {
        $pairs = [];

        foreach ((array) $this->config->get('laranail.authkit-preset.guards', []) as $guard => $options) {
            if (is_string($options['impersonates'] ?? null)) {
                $pairs[] = ['operator' => (string) $guard, 'target' => $options['impersonates']];
            }
        }

        if (count($pairs) > 1) {
            throw new InvalidArgumentException('laranail/authkit-preset: laranail/impersonator takes one operator guard, and more than one mount impersonates.');
        }

        return $pairs[0] ?? null;
    }

    public function configure(): void
    {
        $pair = $this->declared();

        if ($pair === null) {
            return;
        }

        $domains = array_column(AuthPreset::mounts(), 'domain', 'guard');

        if (($domains[$pair['operator']] ?? null) !== ($domains[$pair['target']] ?? null)) {
            throw new InvalidArgumentException('laranail/authkit-preset: impersonation signs in through the session, which does not cross from one mount host to another.');
        }

        foreach ($pair as $guard) {
            if ((array) $this->config->get("laranail.authkit-preset.guards.{$guard}.session_paths") !== []) {
                throw new InvalidArgumentException(sprintf(
                    'laranail/authkit-preset: impersonation signs in through the shared session, and the [%s] guard has one of its own.',
                    $guard,
                ));
            }
        }

        $provider = (string) $this->config->get("auth.guards.{$pair['target']}.provider");
        $model = $this->config->get("auth.providers.{$provider}.model");

        $this->config->set('laranail.impersonator.guards', ['impersonator' => $pair['operator'], 'target' => $pair['target']]);

        $allowed = (array) $this->config->get('laranail.impersonator.targets.allowlist', []);

        if (is_string($model) && ! in_array($model, $allowed, true) && ! in_array($model, array_column(array_filter($allowed, is_array(...)), 'model'), true)) {
            $this->config->set('laranail.impersonator.targets.allowlist.' . $pair['target'], ['model' => $model, 'guard' => $pair['target']]);
        }
    }

    public function listen(Dispatcher $events): void
    {
        $events->listen(ImpersonationStarted::class, fn () => $this->started());
        $events->listen(ImpersonationEnded::class, fn () => $this->ended());
    }

    private function started(): void
    {
        $pair = $this->declared();
        $guard = $pair === null ? null : $this->auth->guard($pair['target']);

        if ($pair === null || ! $guard instanceof SessionGuard || $guard->user() === null) {
            return;
        }

        $session = $guard->getSession();
        $user = $guard->user();
        $default = (string) $this->config->get('auth.defaults.guard');

        // impersonator writes the target's password hash under the default guard's key. AuthKit
        // keys one per guard, so a different default guard would be signed out by it.
        if ($default !== $pair['target']) {
            $session->forget('password_hash_' . $default);
        }

        $session->put('password_hash_' . $pair['target'], $guard->hashPasswordForCookie((string) $user->getAuthPassword()));

        // The operator cannot answer the target's second factor; the operator's own sign-in and the
        // impersonate authorization are what admit them.
        AuthKit::markTwoFactorVerified($session, $pair['target'], $user);
        SessionStamp::start($session, $pair['target']);
    }

    private function ended(): void
    {
        $pair = $this->declared();
        $guard = $pair === null ? null : $this->auth->guard($pair['target']);

        if ($pair !== null && $guard instanceof SessionGuard) {
            $this->forget($guard->getSession(), $pair['target']);
        }
    }

    private function forget(Session $session, string $guard): void
    {
        $session->forget([
            SessionStamp::key($guard),
            AuthKit::TWO_FACTOR_VERIFIED_FOR . '.' . $guard,
            PasswordConfirmationStamp::KEY,
            PasswordConfirmationStamp::CONFIRMED_AT,
        ]);
    }
}
