<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Commands;

use Closure;
use ReflectionClass;
use RuntimeException;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Model;
use Simtabi\Laranail\Package\Tools\Package;
use Simtabi\Laranail\AuthKit\Preset\Enums\AuthenticationFeature;
use Simtabi\Laranail\Package\Tools\Commands\Concerns\ReadsOptions;
use Simtabi\Laranail\Console\Tools\Commands\Concerns\InteractsWithConsoleWriter;
use Simtabi\Laranail\Console\Tools\Commands\Concerns\InteractsWithConsoleServices;
use Simtabi\Laranail\Package\Tools\Commands\InstallCommand as PackageToolsInstallCommand;

/**
 * Installs the Blade preset: config, Tailwind source, optional migrations, and the auth model.
 *
 * The base is package-tools' install command, which carries the `::` name support. laranail/console's
 * display API (`$this->services`) and managed run lifecycle come from its two traits rather than its
 * base class, so neither package has to depend on the other. `handle()` is this command's own: the
 * base's generic publish pipeline would print different steps, and the output here is the contract.
 */
class InstallCommand extends PackageToolsInstallCommand
{
    use InteractsWithConsoleServices;
    use InteractsWithConsoleWriter;
    use ReadsOptions;

    public const string SIGNATURE = 'laranail::authkit-preset.install
        {--stack= : The frontend stack to install}
        {--api : Enable API authentication with Sanctum tokens}
        {--password-reset : Enable password reset flow}
        {--email-verification : Enable email verification flow}
        {--passkeys : Enable passkey authentication, migration, and browser client}
        {--two-factor-authentication : Enable authenticator-app two-factor authentication}
        {--bot-protection : Enable configurable captcha validation on guest forms}
        {--model= : The Eloquent authentication model to configure}
        {--publish-routes : Publish package route files for application ownership}
        {--publish-views : Publish Blade views for application ownership}
        {--dry-run : Preview installation without changing files}
        {--skip=* : Installation steps to skip (model, config, tailwind, passkeys, migrations, routes, views, environment)}
        {--force : Overwrite existing published files}';

    public const string DESCRIPTION = 'Install the laranail/authkit-preset Blade resources';

    private const string TAILWIND_BLADE_SOURCE = "@source '../../vendor/laranail/*/resources/views/**/*.blade.php';";

    private const string PASSKEYS_NPM_PACKAGE = '@laravel/passkeys';

    /** Written only where an env file has no value of its own. */
    private const array SESSION_DEFAULTS = [
        'SESSION_LIFETIME'                           => '60',
        'AUTHKIT_SESSIONS_ABSOLUTE_LIFETIME_MINUTES' => '1440',
        'AUTHKIT_PRESET_REMEMBER_MINUTES'            => '43200',
        'AUTHKIT_PRESET_HOST_COOKIE'                 => 'true',
    ];

    private const array INSTALL_STEPS = ['model', 'config', 'tailwind', 'passkeys', 'migrations', 'routes', 'views', 'environment'];

    public function __construct(Package $package)
    {
        // Listed in `php artisan list`, as it always has been: the base hides install commands by
        // default, so visibility is passed explicitly rather than inherited.
        parent::__construct($package, self::SIGNATURE, hidden: false);

        // The base writes `Install {package}` as the description during construction; restore the
        // one this command has always shown. Both the property and Symfony's copy are set, because
        // the parent constructor has already pushed the property through setDescription().
        $this->description = self::DESCRIPTION;
        $this->setDescription(self::DESCRIPTION);

        // Booted eagerly, as console's own base does, so `$this->services` exists straight after
        // construction rather than only once run() has been entered.
        $this->bootConsoleSupport();
    }

    public function handle(): int
    {
        if (! $this->validateSkippedSteps()) {
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $stack = $this->strOption('stack') ?? ($this->input->isInteractive() ? prompter()->select(
            label: 'Which frontend stack would you like to install?',
            options: ['blade' => 'Blade'],
            default: 'blade',
        )->getResult() : 'blade');

        if ($stack !== 'blade') {
            $this->error(string: 'Only the [blade] stack is currently supported.');

            return self::FAILURE;
        }

        $authModel = $this->input->isInteractive() && ! $this->isStepSkipped('model')
            ? $this->resolveAuthModel(wantsApi: false, wantsPasskeys: false, promptWithoutFeatures: true)
            : null;

        $features = $this->resolveFeatures();
        $wantsApi = in_array(needle: 'api', haystack: $features, strict: true);
        $wantsPasskeys = in_array(needle: 'passkeys', haystack: $features, strict: true);
        $wantsBotProtection = in_array(needle: 'bot-protection', haystack: $features, strict: true);
        $wantsEmailVerification = in_array(needle: 'email-verification', haystack: $features, strict: true);
        $wantsTwoFactorAuthentication = in_array(needle: 'two-factor-authentication', haystack: $features, strict: true);

        // Email verification belongs in this set: Laravel's SendEmailVerificationNotification
        // listener checks the model for MustVerifyEmail, so without that interface registration
        // sends nothing, the verified middleware lets everyone through, and the whole feature is
        // silently inert -- installed, configured, and doing nothing.
        $needsModel = ($wantsApi || $wantsPasskeys || $wantsEmailVerification || $wantsTwoFactorAuthentication) && ! $this->isStepSkipped('model');

        if (! $this->input->isInteractive() && ! $this->isStepSkipped('model')) {
            $authModel = $this->resolveAuthModel(wantsApi: $wantsApi || $wantsTwoFactorAuthentication, wantsPasskeys: $wantsPasskeys, wantsEmailVerification: $wantsEmailVerification);
        } elseif ($needsModel && $authModel === null) {
            $authModel = $this->resolveAuthModel(wantsApi: $wantsApi || $wantsTwoFactorAuthentication, wantsPasskeys: $wantsPasskeys, wantsEmailVerification: $wantsEmailVerification);
        } elseif (! $needsModel) {
            $authModel = null;
        }

        if ($needsModel && $authModel === null) {
            return self::FAILURE;
        }

        if ($authModel !== null && $this->shouldRunStep('model', __('laranail/authkit-preset::installer.model', ['model' => $authModel])) && ! $this->configureAuthModel(model: $authModel, wantsApi: $wantsApi, wantsPasskeys: $wantsPasskeys, wantsEmailVerification: $wantsEmailVerification)) {
            return self::FAILURE;
        }

        if ($this->shouldRunStep('config', __('laranail/authkit-preset::installer.config'))) {
            $this->publishTag(tag: 'laranail::authkit-config');
            $this->publishTag(tag: 'laranail::authkit-preset-config');
            $this->publishTag(tag: 'laranail::otp-assets');
            $this->configureFeatures(features: $features);
        }

        if ($this->shouldRunStep('tailwind', __('laranail/authkit-preset::installer.tailwind'))) {
            $this->configureTailwindSource();
        }

        if ($wantsPasskeys && $this->shouldRunStep('passkeys', __('laranail/authkit-preset::installer.passkeys'))) {
            $this->installPasskeyFrontend(force: (bool) $this->option(key: 'force'));
        }

        // laranail/authkit turns account lockout on by default and fails sign-in closed without its
        // table, so every install publishes it, whichever features were chosen. Since authkit 0.4.0 the
        // lockout, passkey, suspicious-login, one-time-code and session tables are one migration, so
        // this one file also creates the passkeys table and no second publish is needed for it.
        if ($this->shouldRunStep('migrations', __('laranail/authkit-preset::installer.lockout_migration')) && $this->publishMigrationOnce(tag: 'laranail::authkit-table-migrations', name: 'create_authkit_tables')) {
            $this->newLine();
            $this->info(string: 'Account lockout migration published. Run `php artisan migrate` to create the authkit_account_lockouts table, and the other authkit tables with it.');
        }

        if ($wantsTwoFactorAuthentication && $this->shouldRunStep('migrations', __('laranail/authkit-preset::installer.two_factor_migration')) && $this->publishMigrationOnce(tag: 'laranail::authkit-two-factor-migrations', name: 'add_two_factor_authentication_to_users_table')) {
            $this->newLine();
            $this->info(string: 'Two-factor authentication migration published. Run `php artisan migrate` to add the two_factor_method and TOTP fields.');
        }

        if ($wantsApi) {
            if ($this->shouldRunStep('migrations', __('laranail/authkit-preset::installer.sanctum_migration')) && $this->publishMigrationOnce(tag: 'sanctum-migrations', name: 'create_personal_access_tokens_table')) {
                $this->newLine();
                $this->info(string: 'Sanctum token migration published. Run `php artisan migrate` to create the personal_access_tokens table.');
            }
        }

        if ($wantsPasskeys) {
            if (! $dryRun && ! $this->isStepSkipped('passkeys')) {
                $this->line(string: 'The @laravel/passkeys browser client and Blade event handlers were added to resources/js. Run `npm install` and rebuild your frontend assets.');
            }
        }

        if ($authModel !== null && ! $dryRun) {
            $this->newLine();
            $this->info(string: "Authentication model configured: {$authModel}.");
        }

        if (! $dryRun && ! $this->isStepSkipped('migrations')) {
            $this->line(string: 'Migrations were published to the application database/migrations directory. If this model belongs to a module, move the migrations to that module only if its module system owns migration loading.');
        }

        if ($this->option(key: 'publish-routes') && $this->shouldRunStep('routes', __('laranail/authkit-preset::installer.routes'))) {
            $this->publishTag(tag: 'laranail::authkit-preset-routes');
        }

        if ($this->option(key: 'publish-views') && $this->shouldRunStep('views', __('laranail/authkit-preset::installer.views'))) {
            $this->publishTag(tag: 'laranail::authkit-preset-views');
        }

        if ($this->shouldRunStep('environment', __('laranail/authkit-preset::installer.environment'))) {
            $kept = $this->configureEnvironment(wantsBotProtection: $wantsBotProtection);

            // A new application already sets 120, so "only where unset" would never reach it.
            if ($this->input->isInteractive() && in_array('SESSION_LIFETIME', $kept, true)
                && $this->shortenSkeletonLifetime(base_path(path: '.env'), fn (): bool => $this->confirm(
                    __('laranail/authkit-preset::installer.shorten_lifetime'),
                    true,
                ))) {
                $kept = array_values(array_diff($kept, ['SESSION_LIFETIME']));
            }

            foreach ($kept as $key) {
                $this->warn(string: __('laranail/authkit-preset::installer.environment_kept', ['key' => $key, 'value' => self::SESSION_DEFAULTS[$key]]));
            }
        }

        if ($dryRun) {
            $this->info(__('laranail/authkit-preset::installer.dry_run_complete'));

            return self::SUCCESS;
        }

        $this->info(string: 'laranail/authkit-preset is ready. Package routes are registered automatically.');
        $this->line(string: 'Visit /auth/register or /auth/login. Review config/laranail/authkit-preset.php to enable or disable features.');

        if ($wantsApi && ! $this->isStepSkipped('config')) {
            $this->line(string: 'API routes are enabled at /api/auth. Use Sanctum tokens for authentication.');
        }

        if ($wantsBotProtection && ! $this->isStepSkipped('config')) {
            $this->newLine();
            $this->info(string: 'Bot protection enabled for guest forms.');
            $this->line(string: 'Turnstile is the default provider. Set CAPTCHA_PROVIDER to use another supported provider.');
            $this->line(string: 'Add CAPTCHA_SITE_KEY and CAPTCHA_SECRET_KEY to your .env file when the selected provider requires credentials.');
        }

        return self::SUCCESS;
    }

    /** @return array<int, string> */
    private function resolveFeatures(): array
    {
        $explicit = [];

        foreach (['api', 'password-reset', 'email-verification', 'passkeys', 'two-factor-authentication', 'bot-protection'] as $feature) {
            if ($this->input->hasParameterOption(values: '--' . $feature)) {
                $explicit[] = $feature;
            }
        }

        if (! $this->input->isInteractive()) {
            return array_values(array: array_unique(array: array_merge([
                'login',
                'registration',
                'logout',
                'update-profile-information',
                'update-passwords',
            ], $explicit)));
        }

        $featureDescriptions = $this->featureDescriptions();
        $authenticationFeatures = $this->authenticationFeatures();

        $features = prompter()->multiselect(
            label: 'Which authentication feature would you like to enable?',
            options: $authenticationFeatures,
            // MFA changes the login contract, so an installer must opt into it deliberately.
            default: array_values(array_filter(
                array_keys(array: $authenticationFeatures),
                static fn (string $feature): bool => $feature !== 'two-factor-authentication',
            )),
            scroll: count(value: $authenticationFeatures),
            // The prompter forwards every argument to Laravel Prompts, whose multiselect has taken
            // `info` since 0.3.18 (console's floor): the highlighted feature's description shows
            // under the list. Prompts' non-interactive fallback does not render it. laranail/console
            // documents the parameter from 0.1.9, which is why that is this package's floor.
            info: static fn (string $feature): string => $featureDescriptions[$feature] ?? '',
            hint: 'Most features are selected by default. Two-factor authentication requires deliberate opt-in.',
        )->getResult();

        return array_values(array: array_unique(array: array_merge($features, $explicit)));
    }

    /**
     * Each feature's label, keyed by its value.
     *
     * Built from the cases rather than through the enumerator's `labels()`, which types its keys
     * `int|string` because it also serves int-backed and pure enums. Every case here is
     * string-backed, so the keys are strings, as `featureDescriptions()` below already relies on.
     *
     * @return array<string, string>
     */
    private function authenticationFeatures(): array
    {
        $labels = [];

        foreach (AuthenticationFeature::cases() as $feature) {
            $labels[$feature->value] = $feature->label();
        }

        return $labels;
    }

    /** @return array<string, string> */
    private function featureDescriptions(): array
    {
        $descriptions = [];

        foreach (AuthenticationFeature::cases() as $feature) {
            $descriptions[$feature->value] = $feature->description() ?? '';
        }

        return $descriptions;
    }

    private function resolveAuthModel(bool $wantsApi, bool $wantsPasskeys, bool $wantsEmailVerification = false, bool $promptWithoutFeatures = false): ?string
    {
        if (! $promptWithoutFeatures && ! $wantsApi && ! $wantsPasskeys && ! $wantsEmailVerification) {
            return null;
        }

        $models = $this->eloquentAuthModels();

        if (count(value: $models) === 0) {
            if ($promptWithoutFeatures) {
                return null;
            }

            $this->error(string: 'Authentication features require an Eloquent authentication model. No Eloquent auth provider was found in config/auth.php.');

            return null;
        }

        $requestedModel = $this->option(key: 'model');

        if ($requestedModel !== null) {
            if (! array_key_exists(key: $requestedModel, array: $models)) {
                $this->error(string: "The model [{$requestedModel}] is not configured by an Eloquent auth provider.");

                return null;
            }

            return $requestedModel;
        }

        if (! $this->input->isInteractive()) {
            if (count(value: $models) === 1) {
                return array_key_first(array: $models);
            }

            $this->error(string: 'Multiple Eloquent auth models were found. Re-run the installer with --model="App\\Models\\User".');

            return null;
        }

        $options = [];

        foreach ($models as $model => $providers) {
            $options[$model] = $model . ' (' . implode(separator: ', ', array: $providers) . ')';
        }

        return prompter()->select(
            label: 'Which auth provider should receive the authentication traits?',
            options: $options,
            default: array_key_first(array: $models),
        )->getResult();
    }

    /** @return array<string, array<int, string>> */
    private function eloquentAuthModels(): array
    {
        $models = [];

        // @facade-call-exempt: Artisan installer is the composition root for selecting the host authentication model.
        foreach ((array) config(key: 'auth.providers', default: []) as $providerName => $provider) {
            if (! is_array(value: $provider) || ($provider['driver'] ?? null) !== 'eloquent') {
                continue;
            }

            $model = $provider['model'] ?? null;

            if (! is_string(value: $model) || $model === '' || ! is_a(object_or_class: $model, class: Model::class, allow_string: true)) {
                continue;
            }

            $models[$model] ??= [];
            $models[$model][] = (string) $providerName;
        }

        return $models;
    }

    private function configureAuthModel(string $model, bool $wantsApi, bool $wantsPasskeys, bool $wantsEmailVerification = false): bool
    {
        if (! class_exists(class: $model)) {
            $this->error(string: "The configured authentication model [{$model}] could not be loaded.");

            return false;
        }

        $reflection = new ReflectionClass(objectOrClass: $model);
        $file = $reflection->getFileName();

        if ($file === false) {
            $this->error(string: "The authentication model [{$model}] does not have a writable source file.");

            return false;
        }

        return $this->configureModelFile(file: $file, className: $reflection->getShortName(), wantsApi: $wantsApi, wantsPasskeys: $wantsPasskeys, wantsEmailVerification: $wantsEmailVerification);
    }

    private function configureModelFile(string $file, string $className, bool $wantsApi, bool $wantsPasskeys, bool $wantsEmailVerification = false): bool
    {
        if (! is_file(filename: $file) || ! is_readable(filename: $file) || ! is_writable(filename: $file)) {
            $this->error(string: "The authentication model file [{$file}] must be readable and writable.");

            return false;
        }

        $contents = file_get_contents(filename: $file);

        if ($contents === false) {
            $this->error(string: "Unable to read the authentication model file [{$file}].");

            return false;
        }

        if ($wantsApi) {
            $contents = $this->addModelImport(contents: $contents, import: 'Laravel\\Sanctum\\HasApiTokens');
            $contents = $this->addModelTrait(contents: $contents, className: $className, trait: 'HasApiTokens');
        }

        if ($wantsPasskeys) {
            $contents = $this->addModelImport(contents: $contents, import: 'Laravel\\Fortify\\Contracts\\PasskeyUser');
            $contents = $this->addModelImport(contents: $contents, import: 'Simtabi\\Laranail\\AuthKit\\PasskeyAuthenticatable');
            $contents = $this->addModelInterface(contents: $contents, className: $className, interface: 'PasskeyUser');
            $contents = $this->addModelTrait(contents: $contents, className: $className, trait: 'PasskeyAuthenticatable');
        }

        if ($wantsEmailVerification) {
            // A model may already import something else under that short name, usually the
            // framework's trait. A second import would not compile, so name the contract in full.
            $interface = 'MustVerifyEmail';

            if (preg_match(pattern: '/^use\\s+(?!Illuminate\\\\Contracts\\\\Auth\\\\MustVerifyEmail\\s*;)[^;]*\\\\MustVerifyEmail\\s*;/m', subject: $contents) === 1) {
                $interface = '\\Illuminate\\Contracts\\Auth\\MustVerifyEmail';
            } else {
                $contents = $this->addModelImport(contents: $contents, import: 'Illuminate\\Contracts\\Auth\\MustVerifyEmail');
            }

            $contents = $this->addModelInterface(contents: $contents, className: $className, interface: $interface);
        }

        if (file_put_contents(filename: $file, data: $contents) === false) {
            $this->error(string: "Unable to update the authentication model file [{$file}].");

            return false;
        }

        return true;
    }

    private function addModelImport(string $contents, string $import): string
    {
        $shortName = Str::afterLast(subject: $import, search: '\\');

        if (preg_match(pattern: '/^use\\s+[^;]+\\\\' . preg_quote(str: $shortName, delimiter: '/') . '(?:\\s+as\\s+' . preg_quote(str: $shortName, delimiter: '/') . ')?\\s*;/m', subject: $contents) === 1) {
            return $contents;
        }

        $updated = preg_replace(
            pattern: '/^(namespace\\s+[^;]+;)(\\R)/m',
            replacement: "$1$2use {$import};$2",
            subject: $contents,
            limit: 1,
        );

        return $updated ?? $contents;
    }

    private function addModelInterface(string $contents, string $className, string $interface): string
    {
        $updated = preg_replace_callback(
            pattern: '/(\\bclass\\s+' . preg_quote(str: $className, delimiter: '/') . '\\b)([^\\{]*)(\\{)/',
            callback: static function (array $matches) use ($interface): string {
                if (str_contains(haystack: $matches[2], needle: $interface)) {
                    // $matches[0] is the whole match; imploding the array would emit it AND its
                    // three capture groups, duplicating the class declaration on a second run.
                    return $matches[0];
                }

                if (preg_match(pattern: '/implements\\s+([^\\{]+)/', subject: $matches[2]) === 1) {
                    $header = mb_rtrim(string: $matches[2]) . ', ' . $interface;
                    $header .= mb_substr(string: $matches[2], start: mb_strlen(string: mb_rtrim(string: $matches[2])));

                    return $matches[1] . $header . $matches[3];
                }

                $header = mb_rtrim(string: $matches[2]) . ' implements ' . $interface;
                $header .= mb_substr(string: $matches[2], start: mb_strlen(string: mb_rtrim(string: $matches[2])));

                return $matches[1] . $header . $matches[3];
            },
            subject: $contents,
            limit: 1,
        );

        return $updated ?? $contents;
    }

    private function addModelTrait(string $contents, string $className, string $trait): string
    {
        if (preg_match(pattern: '/^\\s*use\\s+' . preg_quote(str: $trait, delimiter: '/') . '\\s*;/m', subject: $contents) === 1) {
            return $contents;
        }

        $updated = preg_replace(
            pattern: '/(\\bclass\\s+' . preg_quote(str: $className, delimiter: '/') . '\\b[^\\{]*\\{)(\\R)/',
            replacement: "$1$2    use {$trait};$2",
            subject: $contents,
            limit: 1,
        );

        return $updated ?? $contents;
    }

    private function configureTailwindSource(?string $cssPath = null): bool
    {
        $cssPath ??= base_path(path: 'resources/css/app.css');

        if (! file_exists(filename: $cssPath)) {
            return false;
        }

        $contents = file_get_contents(filename: $cssPath);

        // The file exists, so false means it could not be read. Say which file, rather than fail
        // with a TypeError on the first string function that receives it.
        if ($contents === false) {
            throw new RuntimeException("Unable to read the CSS entry point [{$cssPath}].");
        }

        if (str_contains(haystack: $contents, needle: self::TAILWIND_BLADE_SOURCE)) {
            return false;
        }

        $frameworkSource = "@source '../../storage/framework/views/*.php';";

        if (str_contains(haystack: $contents, needle: $frameworkSource)) {
            $replacementCount = 0;
            $contents = str_replace(
                search: $frameworkSource,
                replace: $frameworkSource . "\n" . self::TAILWIND_BLADE_SOURCE,
                subject: $contents,
                count: $replacementCount,
            );
        } else {
            $contents = mb_rtrim(string: $contents, characters: "\n") . "\n\n" . self::TAILWIND_BLADE_SOURCE . "\n";
        }

        file_put_contents(filename: $cssPath, data: $contents);

        return true;
    }

    private function installPasskeyFrontend(?string $packagePath = null, ?string $appJsPath = null, ?string $passkeysJsPath = null, bool $force = false): bool
    {
        $packagePath ??= base_path(path: 'package.json');
        $appJsPath ??= base_path(path: 'resources/js/app.js');
        $passkeysJsPath ??= base_path(path: 'resources/js/passkeys.js');
        $changed = false;

        if (file_exists(filename: $packagePath)) {
            $package = json_decode(json: (string) file_get_contents(filename: $packagePath), associative: true);

            if (! is_array(value: $package)) {
                $this->warn(string: 'Could not update package.json because it does not contain valid JSON.');
            } elseif (! isset($package['dependencies'][self::PASSKEYS_NPM_PACKAGE])
                && ! isset($package['devDependencies'][self::PASSKEYS_NPM_PACKAGE])) {
                $package['dependencies'] ??= [];
                $package['dependencies'][self::PASSKEYS_NPM_PACKAGE] = '^0.2.0';
                ksort(array: $package['dependencies']);
                file_put_contents(filename: $packagePath, data: json_encode(value: $package, flags: JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
                $changed = true;
            }
        }

        $sourcePath = __DIR__ . '/../../resources/js/passkeys.js';

        if (file_exists(filename: $sourcePath)) {
            $directory = dirname(path: $passkeysJsPath);

            if (! file_exists(filename: $passkeysJsPath)) {
                if (! is_dir(filename: $directory)) {
                    mkdir(directory: $directory, permissions: 0755, recursive: true);
                }

                copy(from: $sourcePath, to: $passkeysJsPath);
                $changed = true;
            } else {
                $shipped = file_get_contents(filename: $sourcePath);
                $installed = file_get_contents(filename: $passkeysJsPath);

                if ($shipped !== false && $installed !== false && $shipped !== $installed) {
                    if ($force) {
                        $backupPath = $this->passkeysBackupPath(path: $passkeysJsPath);

                        if (! copy(from: $passkeysJsPath, to: $backupPath)) {
                            $this->warn(string: "Could not back up the existing passkey browser client [{$passkeysJsPath}], so it was not replaced. Back it up manually and re-run with --force.");
                        } elseif (copy(from: $sourcePath, to: $passkeysJsPath)) {
                            $changed = true;
                            $this->warn(string: "Replaced the outdated passkey browser client [{$passkeysJsPath}] with the current package version. The previous copy was backed up to [{$backupPath}].");
                        } else {
                            $this->warn(string: "Could not replace the outdated passkey browser client [{$passkeysJsPath}]. Copy [{$sourcePath}] over it manually.");
                        }
                    } else {
                        $this->warn(string: "The passkey browser client [{$passkeysJsPath}] differs from the version shipped by laranail/authkit-preset and may be outdated or contain security fixes. Back up your changes, then delete it or re-run the installer with --force to replace it.");
                    }
                }
            }
        }

        $import = "import './passkeys';";

        if (! file_exists(filename: $appJsPath)) {
            $directory = dirname(path: $appJsPath);

            if (! is_dir(filename: $directory)) {
                mkdir(directory: $directory, permissions: 0755, recursive: true);
            }

            file_put_contents(filename: $appJsPath, data: $import . "\n");
            $changed = true;
        } else {
            $contents = file_get_contents(filename: $appJsPath);

            if ($contents !== false && ! preg_match(pattern: '/import\s+[\'\"]\.\/passkeys[\'\"]\s*;/', subject: $contents)) {
                file_put_contents(filename: $appJsPath, data: mb_rtrim(string: $contents, characters: "\n") . "\n\n" . $import . "\n");
                $changed = true;
            }
        }

        return $changed;
    }

    private function passkeysBackupPath(string $path): string
    {
        $backupPath = $path . '.bak';

        if (! file_exists(filename: $backupPath)) {
            return $backupPath;
        }

        $suffix = date('YmdHis');
        $candidate = "{$backupPath}.{$suffix}";
        $counter = 1;

        while (file_exists(filename: $candidate)) {
            $candidate = "{$backupPath}.{$suffix}." . ++$counter;
        }

        return $candidate;
    }

    /** @param array<int, string> $features */
    private function configureFeatures(array $features, ?string $configPath = null): void
    {
        $configPath ??= config_path(path: 'laranail/authkit-preset.php');

        if (! file_exists(filename: $configPath)) {
            return;
        }

        $contents = file_get_contents(filename: $configPath);

        // The file exists, so false means it could not be read. Say which file, rather than fail
        // with a TypeError on the first string function that receives it.
        if ($contents === false) {
            throw new RuntimeException("Unable to read the published config [{$configPath}].");
        }

        $featureMethods = [
            'login'                      => 'login',
            'registration'               => 'registration',
            'logout'                     => 'logout',
            'update-profile-information' => 'updateProfileInformation',
            'update-passwords'           => 'updatePasswords',
            'api'                        => 'api',
            'password-reset'             => 'passwordReset',
            'email-verification'         => 'emailVerification',
            'passkeys'                   => 'passkeys',
            'two-factor-authentication'  => 'twoFactorAuthentication',
            'bot-protection'             => 'botProtection',
        ];
        $featureLines = [];

        foreach ($featureMethods as $feature => $method) {
            if (in_array(needle: $feature, haystack: $features, strict: true)) {
                $featureLines[] = "        \\Simtabi\\Laranail\\AuthKit\\Preset\\Features::{$method}(),";
            }
        }

        $featureBlock = "    'features' => [\n" . implode(separator: "\n", array: $featureLines) . "\n    ],";
        $contents = preg_replace(
            pattern: "/    'features'\s*=>\s*\[(?:.|\R)*?\n    \],/",
            replacement: $featureBlock,
            subject: $contents,
            limit: 1,
        ) ?? $contents;

        file_put_contents(filename: $configPath, data: $contents);
    }

    /** @return list<string> Session defaults `.env` already sets to something else. */
    private function configureEnvironment(bool $wantsBotProtection, ?string $envPath = null, ?string $envExamplePath = null): array
    {
        $envPath ??= base_path(path: '.env');
        $envExamplePath ??= base_path(path: '.env.example');
        $variables = [];

        // Written true because that is the value production needs and the one a developer is
        // least likely to remember to add. A secure cookie is not sent over plain HTTP, so a
        // local install served over http:// must set this to false -- the comment written above
        // it in .env says so. The reverse default fails silently and in the dangerous direction:
        // a session cookie travelling in clear text over a shared network.
        $variables['SESSION_SECURE_COOKIE'] = 'true';
        $variables += self::SESSION_DEFAULTS;

        if ($wantsBotProtection) {
            $variables['CAPTCHA_PROVIDER'] = 'turnstile';
            $variables['CAPTCHA_SITE_KEY'] = '';
            $variables['CAPTCHA_SECRET_KEY'] = '';
        }

        $kept = $this->keptSessionDefaults(path: $envPath);

        foreach ([$envPath, $envExamplePath] as $path) {
            $this->appendMissingEnvironmentVariables(path: $path, variables: $variables);
        }

        return $kept;
    }

    /**
     * Replace Laravel's own `SESSION_LIFETIME=120` once asked. Any other value was chosen by
     * somebody, so it is left alone and not asked about.
     *
     * @param Closure(): bool $confirmed
     */
    private function shortenSkeletonLifetime(string $path, Closure $confirmed): bool
    {
        $contents = file_exists(filename: $path) ? (string) file_get_contents(filename: $path) : '';
        $skeleton = '/^SESSION_LIFETIME=120[ \t]*(?=\r?$)/m';

        if (preg_match(pattern: $skeleton, subject: $contents) !== 1 || ! $confirmed()) {
            return false;
        }

        file_put_contents(
            filename: $path,
            data: (string) preg_replace($skeleton, 'SESSION_LIFETIME=' . self::SESSION_DEFAULTS['SESSION_LIFETIME'], $contents),
        );

        return true;
    }

    /** @return list<string> */
    private function keptSessionDefaults(string $path): array
    {
        $contents = file_exists(filename: $path) ? (string) file_get_contents(filename: $path) : '';
        $kept = [];

        foreach (self::SESSION_DEFAULTS as $key => $value) {
            if (preg_match(pattern: '/^\s*(?:export\s+)?' . $key . '\s*=(.*)$/m', subject: $contents, matches: $found) === 1
                && mb_trim(string: $found[1], characters: " \t\r\"'") !== $value) {
                $kept[] = $key;
            }
        }

        return $kept;
    }

    /** @param array<string, string> $variables */
    private function appendMissingEnvironmentVariables(string $path, array $variables): void
    {
        if (! file_exists(filename: $path)) {
            return;
        }

        $existing = file_get_contents(filename: $path);

        if ($existing === false) {
            return;
        }

        $missing = [];

        foreach ($variables as $key => $value) {
            if (preg_match(pattern: '/^\s*(?:export\s+)?' . preg_quote(str: $key, delimiter: '/') . '\s*=/m', subject: $existing) === 1) {
                continue;
            }

            $missing[$key] = $value;
        }

        if (count(value: $missing) === 0) {
            return;
        }

        $lines = [];

        foreach ($missing as $key => $value) {
            $lines[] = "{$key}={$value}";
        }

        file_put_contents(filename: $path, data: mb_rtrim(string: $existing, characters: "\n") . "\n\n# Auth Kit environment variables\n" . implode(separator: "\n", array: $lines) . "\n");
    }

    /**
     * Named apart from the base's public, fluent `publish()` / `publishMigrations()`, which queue
     * tags for package-tools' generic install pipeline; this command runs its own `handle()`.
     */
    private function publishTag(string $tag): void
    {
        $parameters = ['--tag' => $tag];

        if ($this->option(key: 'force')) {
            $parameters['--force'] = true;
        }

        $this->call(command: 'vendor:publish', arguments: $parameters);
    }

    /**
     * Publish a migration group only when the application does not already have it.
     *
     * `vendor:publish` stamps a fresh timestamp onto a migration's destination on every run, so
     * publishing the same group twice leaves two files declaring the same table and `migrate`
     * dies with "table already exists". Laravel has no built-in guard for a re-run, so the
     * installer checks for the migration by name before publishing it.
     */
    private function publishMigrationOnce(string $tag, string $name, ?string $migrationPath = null): bool
    {
        if ($this->migrationExists(name: $name, migrationPath: $migrationPath)) {
            $this->newLine();
            $this->line(string: "Skipped [{$name}]: the application already has this migration.");

            return false;
        }

        $this->publishTag(tag: $tag);

        return true;
    }

    private function migrationExists(string $name, ?string $migrationPath = null): bool
    {
        $migrationPath ??= database_path(path: 'migrations');

        if (! is_dir(filename: $migrationPath)) {
            return false;
        }

        // Published migrations are prefixed with a timestamp, so match on the trailing name.
        return glob(pattern: $migrationPath . '/*_' . $name . '.php') !== [];
    }

    private function validateSkippedSteps(): bool
    {
        $unknown = array_diff($this->option('skip'), self::INSTALL_STEPS);

        if ($unknown !== []) {
            $this->error(__('laranail/authkit-preset::installer.invalid_skip', [
                'steps'     => implode(', ', $unknown),
                'supported' => implode(', ', self::INSTALL_STEPS),
            ]));

            return false;
        }

        return true;
    }

    private function isStepSkipped(string $step): bool
    {
        return in_array($step, $this->option('skip'), true);
    }

    private function shouldRunStep(string $step, string $description): bool
    {
        if ($this->isStepSkipped($step)) {
            $this->line(__('laranail/authkit-preset::installer.skipped', ['step' => $step]));

            return false;
        }

        if ($this->option('dry-run')) {
            $this->line(__('laranail/authkit-preset::installer.planned', ['step' => $step, 'description' => $description]));

            return false;
        }

        return true;
    }
}
