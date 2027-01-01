<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Providers;

use Closure;
use LogicException;
use Illuminate\Http\Request;
use Laravel\Fortify\Fortify;
use Illuminate\Routing\Router;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Cache\RateLimiting\Limit;
use Simtabi\Laranail\Package\Tools\Package;
use Illuminate\Contracts\Auth\StatefulGuard;
use Simtabi\Laranail\AuthKit\Preset\Support;
use Simtabi\Laranail\AuthKit\Preset\Features;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Auth\Notifications\ResetPassword;
use Simtabi\Laranail\AuthKit\Support\GuardSetup;
use Simtabi\Laranail\AuthKit\Support\AuthKitBuilder;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Simtabi\Laranail\AuthKit\Preset\Actions\CreateNewUser;
use Simtabi\Laranail\Package\Tools\Enums\DeprecationNotice;
use Simtabi\Laranail\AuthKit\Preset\Commands\InstallCommand;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Simtabi\Laranail\AuthKit\Contracts\RegistrationPolicyInterface;
use Simtabi\Laranail\Package\Tools\Providers\PackageServiceProvider;
use Simtabi\Laranail\AuthKit\Preset\Services\MountRegistrationPolicy;
use Simtabi\Laranail\Package\Tools\Support\Routing\BareRouteNameAliases;
use Simtabi\Laranail\AuthKit\Preset\View\Components\OptionalSocialButtons;
use Simtabi\Laranail\AuthKit\Preset\View\Components\DeprecatedSocialButtons;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\RequireTwoFactorEnrolment;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\ScopePasswordConfirmation;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\PreventAuthenticatedPageCaching;

class PresetServiceProvider extends PackageServiceProvider
{
    /** The canonical namespace: the composer package name, so a reader can trace a key to a package. */
    public const string VIEW_NAMESPACE = 'laranail/authkit-preset';

    public const string TRANSLATION_NAMESPACE = 'laranail/authkit-preset';

    /** Blade component tags cannot contain a forward slash; this alias resolves the same paths. */
    public const string COMPONENT_NAMESPACE = 'laranail-authkit-preset';

    public function configurePackage(Package $package): void
    {
        $package
            ->name('laranail/authkit-preset')
            ->publish(
                ['config/laranail/authkit-preset.php' => config_path('laranail/authkit-preset.php')],
                'laranail::authkit-preset-config',
            )
            ->publish(
                [
                    'routes/web.php'         => base_path('routes/laranail-authkit-preset-web.php'),
                    'routes/web-mount.php'   => base_path('routes/laranail-authkit-preset-web-mount.php'),
                    'routes/web-account.php' => base_path('routes/laranail-authkit-preset-web-account.php'),
                ],
                'laranail::authkit-preset-routes',
            )
            ->publish(
                ['resources/views' => resource_path('views/vendor/laranail/authkit-preset')],
                'laranail::authkit-preset-views',
            )
            ->publish(
                ['lang' => lang_path('vendor/laranail/authkit-preset')],
                'laranail::authkit-preset-lang',
            )
            ->publish(
                ['resources/dist' => public_path('vendor/laranail-authkit-preset')],
                'laranail::authkit-preset-assets',
            )
            ->publish(
                ['stubs/tests/Feature/AuthKit/AuthKitAcceptanceTest.php' => base_path('tests/Feature/AuthKit/AuthKitAcceptanceTest.php')],
                'laranail::authkit-preset-tests',
            );
    }

    public function packageRegistered(): void
    {
        // The install command's package-tools base takes the Package in its constructor, which the
        // container cannot autowire. Binding it here keeps the command registered by class name,
        // so it is still only constructed when Artisan resolves it.
        $this->app->bind(InstallCommand::class, fn (): InstallCommand => new InstallCommand($this->package));

        $this->mergeConfigFrom($this->packagePath('config/laranail/authkit-preset.php'), 'laranail.authkit-preset');

        // `->preset(...)` in AuthKit's chain: pages, templates, branding and the rest of this config.
        AuthKitBuilder::macro('preset', function (Closure $preset): AuthKitBuilder {
            /** @var AuthKitBuilder $this */
            $preset(app(Support\PresetSetup::class));

            return $this;
        });

        // `->mount(...)` inside AuthKit's registerGuard(): the same GuardBuilder as
        // AuthPreset::addGuard(), filled with what that call already said about the guard.
        GuardSetup::macro('mount', function (Closure $mount): GuardSetup {
            /** @var GuardSetup $this */
            return $this->after(static function (GuardSetup $guard) use ($mount): void {
                $builder = Support\AuthPreset::addGuard($guard->name())->provider($guard->providerName());
                if (($model = $guard->modelClass()) !== null) {
                    $builder->model($model);
                }

                if (($table = $guard->resetTableName()) !== null) {
                    $builder->resetTable($table);
                }

                if (($remember = config('auth.guards.' . $guard->name() . '.remember')) !== null) {
                    $builder->rememberFor((int) $remember);
                }

                $mount($builder);
                $builder->register();
            });
        });

        // After every register(), so a guard declared in one is seen, and before impersonator
        // boots and reads its own config.
        if (class_exists(\Simtabi\Laranail\Impersonator\Laravel\ImpersonationManager::class)) {
            $this->app->booting(fn () => $this->app->make(Support\ImpersonationBridge::class)->configure());
        }

        // Fortify retains its profile action as a singleton. Resolve the email link at call time
        // so its injected service cannot keep another request's guard or mutate shared config.
        $this->app->when(\Simtabi\Laranail\AuthKit\Services\EmailChange::class)
            ->needs(ConfigRepository::class)
            ->give(fn ($app): Support\EmailChangeConfiguration => new Support\EmailChangeConfiguration(
                $app['config'],
                $app['url'],
                $app['router'],
            ));

        // Fortify registers its own POST endpoints at the application root -- /login, /logout,
        // /forgot-password, /reset-password, /user/* -- in parallel with the ones this package
        // mounts under its configured prefix. That is not cosmetic duplication:
        //
        //  - Route names are a flat global registry, so login.store, logout, password.email and
        //    password.update were each claimed twice and route() resolved to whichever won.
        //  - The root copies carried neither the captcha nor the throttle this package attaches,
        //    so POST /login took unlimited un-throttled, un-captcha'd credential attempts while
        //    the /auth copy was correctly protected.
        //  - Disabling a feature removed only this package's routes; Fortify's shadow stayed
        //    reachable and answered 302 where the application expected 404.
        //
        // Registered here rather than in boot() because every provider's register() runs before
        // any provider's boot(), so this lands before Fortify::configureRoutes() reads the flag
        // whatever order the providers resolve in.
        Fortify::ignoreRoutes();

        config()->set(
            'laranail.authkit.two_factor.enabled',
            Features::enabled(Features::twoFactorAuthentication()),
        );

        // This package ships the routes and views, so its redirect keys are the ones an
        // application sets. The core reads its own key, so without this the preset's
        // redirects.* block was inert -- documented, configurable, and ignored. Resolved at
        // read time so a value set after boot still applies; null defers to the core.
        AuthKit::resolveRedirectsUsing(
            fn (string $key): ?string => Support\AuthPreset::redirectFor($key, in_array($key, ['after_logout', 'after_password_reset'], true) ? 'login' : 'dashboard')
                ?? config(key: "laranail.authkit-preset.redirects.{$key}"),
        );

        // Fortify derives several destinations from fortify.home, whose default is '/home' -- a
        // route Laravel has not shipped since Breeze replaced the old make:auth scaffolding.
        // Passkey sign-in reads it through Fortify::redirects('login'), so a successful passkey
        // login redirected to a URL that does not exist while password login went to the right
        // place. Point it at the same destination the rest of this package uses.
        config()->set('fortify.home', Support\AuthPreset::afterLoginRedirect());
        config()->set('passkeys.redirect', Support\AuthPreset::afterLoginRedirect());
        config()->set('passkeys.guard', Support\AuthPreset::guard());

        // Registration on an additional mount creates and validates against that guard's provider
        // model, not the primary model AuthKit's create-user action resolves by default.
        Fortify::createUsersUsing(CreateNewUser::class);

        // Every path that creates an account asks AuthKit's registration policy. extend() wraps
        // whatever is bound, an application's own policy included, and only ever narrows it.
        $this->app->extend(
            RegistrationPolicyInterface::class,
            static fn (RegistrationPolicyInterface $policy): RegistrationPolicyInterface => new MountRegistrationPolicy($policy),
        );

        // Hand the core's Turnstile rule over only while this package is actually protecting the
        // unauthenticated forms, which it does through ValidateCaptcha on register, login,
        // forgot-password and reset-password. Running both would validate a single-use token
        // twice and fail a legitimate submission.
        //
        // Doing it unconditionally was worse than the double validation it avoided:
        // ValidateCaptcha returns early unless bot protection is an enabled feature, and that
        // feature is not in the shipped defaults -- so an application that had deliberately
        // switched the core's Turnstile on lost it and got nothing in its place.
        if (Features::enabled(Features::botProtection())) {
            config()->set('laranail.authkit.turnstile.enabled', false);
        }
        // A mount asking for a captcha of its own would answer the same widget twice.
        $mountCaptcha = array_filter((array) config('laranail.authkit-preset.guards', []), static fn (mixed $mount): bool => is_array($mount) && ($mount['captcha'] ?? false) === true);

        if ($mountCaptcha !== [] && config('laranail.authkit.turnstile.enabled')) {
            throw new LogicException(sprintf(
                'laranail/authkit-preset: the [%s] mount uses captcha() while AuthKit\'s Turnstile is on; turn one off, or enable the bot-protection feature.',
                (string) array_key_first($mountCaptcha),
            ));
        }

        config()->set('laranail.captcha.provider', config('laranail.authkit-preset.bot_protection.provider', 'turnstile'));
    }

    public function packageBooted(): void
    {
        Support\SessionDefaults::apply($this->app->make(ConfigRepository::class));

        // AuthKit sends an unfinished account to this mount's onboarding page, unless the
        // application named another.
        if (config(key: 'laranail.authkit.onboarding.path') === '/auth/onboarding/{step}') {
            config()->set('laranail.authkit.onboarding.path', '/' . trim(Support\AuthPreset::webPrefix(), '/') . '/onboarding/{step}');
        }

        $this->registerCommands();
        $this->registerComponents();
        $this->loadViews();
        $this->loadTranslations();
        $this->registerFortifyViews();
        $this->resolveBareRouteNames();
        $this->registerRateLimiters();
        $this->bindStatefulGuard();

        $this->loadRoutes();

        $this->app->booted(function (): void {
            // Both of these have to wait for boot. laravel/passkeys merges its own config in its
            // provider, and the web middleware group is assembled from the application's
            // bootstrap, so setting either during register() is overwritten or lands nowhere.

            // laravel/passkeys derives the WebAuthn relying-party id from the host of app.url,
            // and WebAuthn forbids an IP address there. A local install writes 127.0.0.1, so
            // every ceremony fails in the browser with an opaque SecurityError. 'localhost' is a
            // valid relying-party id and is what such a host means in practice.
            $host = parse_url((string) config(key: 'app.url'), PHP_URL_HOST);

            if (is_string($host) && filter_var($host, FILTER_VALIDATE_IP) !== false) {
                config()->set('passkeys.relying_party_id', 'localhost');
            }

            // Fortify copies this in register(), before an application or test bootstrap has
            // necessarily set app.key. Passkeys refuses a null secret when generating options.
            $secret = config(key: 'passkeys.user_handle_secret');
            if (! is_string($secret) || $secret === '') {
                config()->set('passkeys.user_handle_secret', (string) config(key: 'app.key'));
            }

            $this->trustMountOrigins();
            $this->keepApiOffOtherMounts();
            $this->connectImpersonation();
            $this->separateGuardSessions();
            $this->linkMailsToMounts();

            // Applied to the whole web group rather than to this package's routes alone, because
            // the pages that leak are the application's own -- a dashboard, an account page --
            // not the login form. The middleware returns early for a guest.
            $this->app->make('router')->pushMiddlewareToGroup('web', PreventAuthenticatedPageCaching::class);
            $this->app->make('router')->pushMiddlewareToGroup('web', ScopePasswordConfirmation::class);

            // For the application's own pages, such as a mount's dashboard outside this package.
            $this->app->make('router')->aliasMiddleware(RequireTwoFactorEnrolment::ALIAS, RequireTwoFactorEnrolment::class);
        });
    }

    /** The recipient's mount's name for a route, or null when no mount of theirs registers it. */
    private static function mountRouteName(object $account, string $route): ?string
    {
        $mount = Support\AuthPreset::mountForAccount($account);
        $name = $mount === null ? null : $mount['name'] . $route;

        return $name !== null && app('router')->has($name) ? $name : null;
    }

    /**
     * A passkey ceremony is refused from an origin not listed, and Passkeys lists only app.url.
     * A mount's host is added with app.url's scheme and port. The browser still requires the
     * relying-party id to be that host or a parent of it.
     */
    private function trustMountOrigins(): void
    {
        $domains = Support\AuthPreset::mountDomains();

        if ($domains === []) {
            return;
        }

        $config = $this->app->make(ConfigRepository::class);
        $url = (string) $config->get('app.url');
        $scheme = parse_url($url, PHP_URL_SCHEME) ?: 'https';
        $port = parse_url($url, PHP_URL_PORT);

        $origins = array_map(
            static fn (string $domain): string => $scheme . '://' . $domain . ($port ? ':' . $port : ''),
            $domains,
        );

        $config->set('passkeys.allowed_origins', array_values(array_unique([...(array) $config->get('passkeys.allowed_origins', []), ...$origins])));
    }

    /**
     * The reset and verification mails link to the bare `password.reset` and `verification.verify`,
     * which are the primary mount's. A link asked for on another mount, or for a mount with its own
     * host, points at that mount instead; a host-bound route also takes its host from config rather
     * than from the request's Host header. A callback the application set first is left alone.
     */
    private function linkMailsToMounts(): void
    {
        if (count(Support\AuthPreset::mounts()) === 1 && Support\AuthPreset::mountDomains() === []) {
            return;
        }

        if (ResetPassword::$createUrlCallback === null) {
            ResetPassword::createUrlUsing(static function (mixed $notifiable, string $token): string {
                $parameters = ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()];
                $name = self::mountRouteName($notifiable, 'password.reset');

                return $name === null ? url(route('password.reset', $parameters, false)) : route($name, $parameters);
            });
        }

        if (VerifyEmail::$createUrlCallback === null) {
            VerifyEmail::createUrlUsing(static fn (mixed $notifiable): string => URL::temporarySignedRoute(
                self::mountRouteName($notifiable, 'verification.verify') ?? 'verification.verify',
                now()->addMinutes((int) config('auth.verification.expire', 60)),
                ['id' => $notifiable->getKey(), 'hash' => sha1((string) $notifiable->getEmailForVerification())],
            ));
        }
    }

    /**
     * Fortify binds StatefulGuard to its single configured guard, so its password confirmation
     * checked an additional mount's attempt against the primary population. On a mounted route the
     * mount's guard is used; everywhere else Fortify's answer is kept.
     *
     * Bound at boot: package discovery registers this provider before Fortify, so a binding made in
     * register() is overwritten by Fortify's own.
     */
    private function bindStatefulGuard(): void
    {
        $this->app->bind(StatefulGuard::class, static function ($app): StatefulGuard {
            $name = Support\AuthPreset::mountGuardForCurrentRoute()
                ?? $app->make(ConfigRepository::class)->get('fortify.guard');
            $guard = $app->make(AuthFactory::class)->guard($name);

            if (! $guard instanceof StatefulGuard) {
                throw new LogicException(sprintf(
                    'The [%s] guard used by laranail/authkit-preset routes must be a stateful guard.',
                    (string) $name,
                ));
            }

            return $guard;
        });
    }

    /**
     * `<x-laranail-authkit-preset::social-buttons />` is the component's name. Blade class aliases
     * are a flat registry, so the bare `authkit-social-buttons` it shipped under could be claimed
     * by any sibling package or the application; the scoped name cannot.
     *
     * The bare `<x-authkit-social-buttons />` stays registered, through a deprecated delegate that
     * renders the same thing and announces itself once, so a published login or register view
     * keeps compiling. Earliest removal: the next minor after 0.1.
     */
    private function registerComponents(): void
    {
        Blade::component(OptionalSocialButtons::class, self::COMPONENT_NAMESPACE . '::social-buttons');
        Blade::component(DeprecatedSocialButtons::class, 'authkit-social-buttons');
    }

    /**
     * Named limiters for the preset's pages.
     *
     * A bare `throttle:n,m` shares one counter across every route in the same request signature:
     * authenticated routes all count against the account and guest routes all count against the
     * client IP. These names are vendor-scoped and each one returns both an account limit and a
     * client-IP limit with explicit keys, so an endpoint cannot spend another endpoint's budget
     * and one account cannot exhaust another account's allowance from the same address. An
     * application can tune `laranail.authkit-preset.throttles.*` without replacing the limiter.
     */
    private function registerRateLimiters(): void
    {
        $limiter = $this->app->make(RateLimiter::class);

        foreach ([
            'password-confirmation'     => ['password_confirmation', 5, 10, 1],
            'password-update'           => ['password_update', 5, 10, 1],
            'two-factor-begin'          => ['two_factor_begin', 10, 20, 1],
            'two-factor-confirm'        => ['two_factor_confirm', 5, 10, 1],
            'two-factor-disable'        => ['two_factor_disable', 5, 10, 1],
            'two-factor-recovery-codes' => ['two_factor_recovery_codes', 5, 10, 1],
            'two-factor-challenge'      => ['two_factor_challenge', 5, 5, 1],
            'login'                     => ['login', 10, 10, 1],
            'register'                  => ['register', 10, 10, 1],
            'password-email'            => ['password_email', 10, 10, 1],
            'password-reset'            => ['password_reset', 10, 10, 1],
            'passkey'                   => ['passkey', 10, 10, 1],
            'verification'              => ['verification', 6, 12, 1],
            'email-change'              => ['email_change', 6, 12, 1],
            'profile-update'            => ['profile_update', 10, 20, 1],
        ] as $name => [$endpoint, $maxAttempts, $perIpMaxAttempts, $decayMinutes]) {
            $limiter->for(
                'laranail-authkit-preset-' . $name,
                $this->endpointLimit($endpoint, $maxAttempts, $perIpMaxAttempts, $decayMinutes),
            );
        }
    }

    /** @return Closure(Request): list<Limit> */
    private function endpointLimit(string $endpoint, int $maxAttempts, int $perIpMaxAttempts, int $decayMinutes): Closure
    {
        return function (Request $request) use ($endpoint, $maxAttempts, $perIpMaxAttempts, $decayMinutes): array {
            $config = $this->app->make(ConfigRepository::class);
            $budget = $config->get('laranail.authkit-preset.throttles.' . $endpoint, []);
            $budget = is_array($budget) ? $budget : [];
            // A mount may set its own figures, and its counters stay apart from the other mounts'.
            $guard = Support\AuthPreset::guardForCurrentRoute();
            $own = $config->get('laranail.authkit-preset.guards.' . $guard . '.throttles.' . $endpoint);
            $budget = is_array($own) ? array_merge($budget, $own) : $budget;
            $scope = $guard === Support\AuthPreset::guard() ? '' : $guard . ':';

            $userAttempts = max(1, (int) ($budget['max_attempts'] ?? $maxAttempts));
            $ipAttempts = max(1, (int) ($budget['per_ip_max_attempts'] ?? $perIpMaxAttempts));
            $minutes = max(1, (int) ($budget['decay_minutes'] ?? $decayMinutes));

            $limits = [
                Limit::perMinutes($minutes, $ipAttempts)
                    ->by('authkit-preset:' . $endpoint . ':ip:' . $scope . ($request->ip() ?? 'unknown')),
            ];

            $user = $request->user();

            if ($user instanceof Authenticatable) {
                $limits[] = Limit::perMinutes($minutes, $userAttempts)
                    ->by('authkit-preset:' . $endpoint . ':user:' . $guard . ':' . (string) $user->getAuthIdentifier());
            }

            return $limits;
        };
    }

    /**
     * AuthKit's REST API signs in the primary guard, so an additional mount's host does not serve
     * it. A route with a `domain` of its own already answers there and nowhere else.
     */
    private function keepApiOffOtherMounts(): void
    {
        if (Support\AuthPreset::mountDomains() === []) {
            return;
        }

        $prefix = AuthKit::apiRouteNamePrefix();

        foreach ($this->app->make('router')->getRoutes()->getRoutes() as $route) {
            if ($route->getDomain() === null && str_starts_with((string) $route->getName(), $prefix)) {
                $route->middleware(\Simtabi\Laranail\AuthKit\Preset\Http\Middleware\RefuseForeignMountHost::class . ':primary');
            }
        }
    }

    private function separateGuardSessions(): void
    {
        $paths = array_column((array) config(key: 'laranail.authkit-preset.guards', default: []), 'session_paths');

        if (array_filter($paths) !== []) {
            // Global, so it runs before the `web` group starts the session.
            $this->app->singleton(\Simtabi\Laranail\AuthKit\Preset\Http\Middleware\SelectGuardSession::class);
            $this->app->make(\Illuminate\Contracts\Http\Kernel::class)->pushMiddleware(\Simtabi\Laranail\AuthKit\Preset\Http\Middleware\SelectGuardSession::class);
        }
    }

    private function connectImpersonation(): void
    {
        if (! class_exists(\Simtabi\Laranail\Impersonator\Laravel\ImpersonationManager::class)) {
            return;
        }

        $bridge = $this->app->make(Support\ImpersonationBridge::class);

        if ($bridge->declared() === null) {
            return;
        }

        $bridge->listen($this->app->make(\Illuminate\Contracts\Events\Dispatcher::class));

        // impersonator allows any signed-in operator when no gate is defined. Declaring which
        // guard may impersonate is not saying which of its users, so nobody may until the
        // application defines the ability.
        $gate = $this->app->make(\Illuminate\Contracts\Auth\Access\Gate::class);
        $ability = (string) config(key: 'laranail.impersonator.authorization.gate_ability', default: 'impersonate');

        if ($ability !== '' && ! $gate->has($ability)) {
            $gate->define($ability, static fn (): bool => false);
        }

        // In the `web` group, so it refuses before a route asks the operator for the target's
        // password. API routes are not in that group and take it one by one.
        $refusal = \Simtabi\Laranail\AuthKit\Preset\Http\Middleware\RefuseWhileImpersonating::class;
        $router = $this->app->make('router');
        $router->pushMiddlewareToGroup('web', $refusal);

        foreach ($router->getRoutes()->getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), AuthKit::apiRouteNamePrefix())) {
                $route->middleware($refusal);
            }
        }
    }

    private function registerFortifyViews(): void
    {
        Fortify::confirmPasswordView(fn () => view(Support\AuthPreset::view('confirm-password')));

        if (! Features::enabled(Features::login())) {
            return;
        }

        Fortify::loginView(fn () => view(Support\AuthPreset::view('login')));

        if (Features::enabled(Features::registration())) {
            Fortify::registerView(fn () => view(Support\AuthPreset::view('register')));
        }

        if (Features::enabled(Features::passwordReset())) {
            Fortify::requestPasswordResetLinkView(fn () => view(Support\AuthPreset::view('forgot-password')));
            Fortify::resetPasswordView(fn (Request $request) => view(Support\AuthPreset::view('reset-password'), [
                'request' => $request,
            ]));
        }

        if (Features::enabled(Features::emailVerification())) {
            Fortify::verifyEmailView(fn () => view(Support\AuthPreset::view('verify-email')));
        }
    }

    private function registerCommands(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([
            InstallCommand::class,
        ]);
    }

    /**
     * The canonical namespace is the composer package name: laranail/authkit-preset.
     *
     * Blade's component-tag parser cannot use it. Its name pattern is x[-\:]([\w\-\:\.]*), which
     * has no forward slash, so <x-laranail/authkit-preset::layout /> truncates at the slash and is
     * emitted as literal text rather than compiled. The hyphen form is therefore registered as an
     * alias over the *same resolved paths* -- including the application's published override
     * directory -- so component tags keep working and both spellings find the same file.
     */
    private function loadViews(): void
    {
        $this->loadViewsFrom($this->packagePath('resources/views'), self::VIEW_NAMESPACE);

        $views = $this->app->make('view');
        $finder = $views->getFinder();

        // ViewFinderInterface does not declare getHints(); Laravel's FileViewFinder does, and so
        // must any finder an application swaps in, or the alias below has no paths to copy.
        if (! method_exists($finder, 'getHints')) {
            throw new LogicException(sprintf(
                'laranail/authkit-preset needs a view finder that exposes getHints(); [%s] does not.',
                $finder::class,
            ));
        }

        $views->addNamespace(
            self::COMPONENT_NAMESPACE,
            $finder->getHints()[self::VIEW_NAMESPACE] ?? [],
        );
    }

    private function loadTranslations(): void
    {
        // Laravel resolves overrides from lang/vendor/{namespace}, so the namespace and the
        // publish destination must agree exactly.
        $this->loadTranslationsFrom($this->packagePath('lang'), self::TRANSLATION_NAMESPACE);
    }

    private function loadRoutes(): void
    {
        $this->registerRoutes();
    }

    /**
     * Let a bare route name still resolve to this package's vendor-scoped one.
     *
     * Route names are a flat global registry, so this package registers `laranail-auth.login`
     * rather than `login`, where a second claimant would silently win. A great deal of code
     * resolves the bare names regardless, and most of it is not ours to edit: Laravel's own guest
     * redirect calls route('login'), the verified middleware resolves verification.notice, the
     * password-reset and email-verification notifications build their links from password.reset
     * and verification.verify, and any third-party package may do the same.
     *
     * The work is done by package-tools' shared BareRouteNameAliases, which hooks
     * URL::resolveMissingNamedRoutesUsing(). That hook is consulted only for a name that is *not*
     * found, so it covers every caller and cannot shadow anything: an application's own `login`
     * route keeps winning. It also chains to whichever resolver a sibling package installed first.
     *
     * Two are installed, API first, so the web one is consulted first and falls through to it,
     * which is the order the hand-rolled resolver tried its candidates in:
     *
     *  - web: any bare name => the configured web prefix (`laranail-auth.`).
     *  - API: the old `api.*` names and any other bare name => the API prefix
     *    (`laranail-auth-api.`); `api.login` was the old bare name for `laranail-auth-api.login`.
     *
     * Both are silent (DeprecationNotice::None): the bare names are kept on purpose, because the
     * framework itself reads them back, so there is nothing for a host to migrate away from.
     * A prefix configured empty installs nothing for that surface, as before.
     */
    private function resolveBareRouteNames(): void
    {
        $router = $this->app->make(Router::class);
        $url = $this->app->make(UrlGenerator::class);

        $api = AuthKit::apiRouteNamePrefix();

        if ($api !== '') {
            BareRouteNameAliases::install(
                router: $router,
                url: $url,
                package: 'laranail/authkit-preset',
                prefixes: ['api.' => $api, '' => $api],
                notice: DeprecationNotice::None,
            );
        }

        $web = Support\AuthPreset::routeNamePrefix();

        if ($web !== '') {
            BareRouteNameAliases::install(
                router: $router,
                url: $url,
                package: 'laranail/authkit-preset',
                prefixes: ['' => $web],
                notice: DeprecationNotice::None,
            );
        }
    }

    /**
     * The missing-route resolver installed before this one, if any.
     *
     * @deprecated Since 0.1. Delegates to package-tools'
     *             {@see BareRouteNameAliases::previousResolver()}, which is the single place that
     *             reads the protected UrlGenerator property and fails loudly if a framework
     *             upgrade renames it. Earliest removal: the next minor after 0.1.
     */
    private function previousMissingNamedRouteResolver(): mixed
    {
        return BareRouteNameAliases::previousResolver($this->app->make(UrlGenerator::class));
    }

    /**
     * The vendor-scoped names a bare one might have been written as.
     *
     * @deprecated Since 0.1. No longer consulted: the candidates are now the prefix pairs passed to
     *             {@see BareRouteNameAliases} in {@see resolveBareRouteNames()}. Kept, unchanged,
     *             so the mapping it documents stays readable beside its replacement. Earliest
     *             removal: the next minor after 0.1.
     *
     * @return array<int, string>
     */
    private function routeNameCandidates(string $name): array
    {
        $candidates = [];

        $web = Support\AuthPreset::routeNamePrefix();

        if ($web !== '' && ! str_starts_with($name, $web)) {
            $candidates[] = $web . $name;
        }

        // `api.login` was the old bare name; the API now registers under its own prefix without
        // that segment, so the two have to be reconciled here rather than at every call site.
        $api = AuthKit::apiRouteNamePrefix();

        if ($api !== '' && ! str_starts_with($name, $api)) {
            $candidates[] = $api . (str_starts_with($name, 'api.') ? substr($name, 4) : $name);
        }

        return $candidates;
    }

    private function registerRoutes(): void
    {
        if (config(key: 'laranail.authkit-preset.routes.mode', default: 'package') !== 'package') {
            return;
        }

        $this->loadRoutesFrom($this->packagePath('routes/web.php'));
    }
}
