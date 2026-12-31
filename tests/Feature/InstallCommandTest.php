<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Simtabi\Laranail\AuthKit\Preset\Commands\InstallCommand;

it('offers one feature selection with API, passkeys, and bot protection choices', function (): void {
    $command = Artisan::all()['laranail::authkit-preset.install'];

    expect($command->getDefinition()->hasOption('api'))->toBeTrue()
        ->and($command->getDefinition()->hasOption('passkeys'))->toBeTrue()
        ->and($command->getDefinition()->hasOption('bot-protection'))->toBeTrue()
        ->and($command->getDefinition()->hasOption('guard'))->toBeFalse();

    $reflection = new ReflectionClass(InstallCommand::class);
    $inputProperty = $reflection->getParentClass()->getProperty('input');
    $resolver = $reflection->getMethod('resolveFeatures');

    $inputProperty->setValue($command, new ArrayInput([], $command->getDefinition()));
    $inputProperty->getValue($command)->setInteractive(false);

    expect($resolver->invoke($command))->toBe([
        'login',
        'registration',
        'logout',
        'update-profile-information',
        'update-passwords',
    ]);

    $inputProperty->setValue($command, new ArrayInput([
        '--api'                => true,
        '--passkeys'           => true,
        '--bot-protection'     => true,
        '--email-verification' => true,
        '--password-reset'     => true,
    ], $command->getDefinition()));
    $inputProperty->getValue($command)->setInteractive(false);

    expect($resolver->invoke($command))->toContain('api')
        ->toContain('passkeys')
        ->toContain('bot-protection')
        ->toContain('email-verification')
        ->toContain('password-reset');
});

it('uses Enumerator feature metadata for interactive feature choices', function (): void {
    $command = Artisan::all()['laranail::authkit-preset.install'];
    $reflection = new ReflectionClass(InstallCommand::class);
    $features = $reflection->getMethod('authenticationFeatures');
    $descriptions = $reflection->getMethod('featureDescriptions');

    expect($features->invoke($command))->toMatchArray([
        'login'        => 'Login',
        'registration' => 'Registration',
    ]);

    // Every feature has a description to show, and the prompt is given them: until 2026-12 they
    // were computed and dropped, on a mistaken belief that the prompter could not show them.
    $shown = $descriptions->invoke($command);
    expect(array_keys($shown))->toBe(array_keys($features->invoke($command)))
        ->and(array_filter($shown, static fn (string $text): bool => $text === ''))->toBe([])
        ->and(file_get_contents(dirname(__DIR__, 2) . '/src/Commands/InstallCommand.php'))
        ->toContain('info: static fn (string $feature): string => $featureDescriptions[$feature]');
});

it('shows the highlighted feature\'s description through the prompter', function (): void {
    // Drives the real prompter and Prompts renderer with the closure shape the installer passes.
    // Prompts keeps its fallback switch in static state, and an earlier test that ran an Artisan
    // command turns it on. Testbench clears that state between tests only from 11.x releases
    // later than 11.0.0, so on the lowest dependency set the multiselect fell back to Laravel's
    // own question and never rendered the description. Clearing it here keeps the test honest on both.
    Laravel\Prompts\Prompt::flushState();
    Laravel\Prompts\Prompt::fake([Laravel\Prompts\Key::ENTER]);
    $descriptions = ['login' => 'Adds the web login form and authentication endpoint.'];

    prompter()->multiselect(
        label: 'Which authentication feature would you like to enable?',
        options: ['login' => 'Login'],
        default: ['login'],
        info: static fn (string $feature): string => $descriptions[$feature] ?? '',
    );

    Laravel\Prompts\Prompt::assertOutputContains('Adds the web login form and authentication endpoint.');
});

it('uses the laranail console prompter for interactive selections', function (): void {
    $source = file_get_contents(dirname(__DIR__, 2) . '/src/Commands/InstallCommand.php');

    expect(function_exists('prompter'))->toBeTrue()
        ->and(prompter()->getPrompts()->has('select'))->toBeTrue()
        ->and(prompter()->getPrompts()->has('multiselect'))->toBeTrue()
        ->and($source)->not->toContain('Laravel\\Prompts')
        ->and(mb_substr_count($source, 'prompter()->select'))->toBe(2)
        ->and(mb_substr_count($source, 'prompter()->multiselect'))->toBe(1);

    expect($source)->toContain('Which auth provider should receive the authentication traits?')
        ->and(mb_strpos($source, '$authModel = $this->input->isInteractive()'))
        ->toBeLessThan(mb_strpos($source, '$features = $this->resolveFeatures()'));
});

it('writes the selected feature set without retaining deselected features', function (): void {
    $command = Artisan::all()['laranail::authkit-preset.install'];
    $reflection = new ReflectionClass(InstallCommand::class);
    $configurator = $reflection->getMethod('configureFeatures');
    $configPath = tempnam(sys_get_temp_dir(), 'authkit-preset-config-');
    $source = file_get_contents(dirname(__DIR__, 2) . '/config/laranail/authkit-preset.php');

    file_put_contents($configPath, $source);

    try {
        $configurator->invoke($command, ['login', 'registration', 'api'], $configPath);
        $contents = file_get_contents($configPath);

        expect($contents)
            ->toContain('Features::login()')
            ->toContain('Features::registration()')
            ->toContain('Features::api()')
            ->not->toContain('Features::logout()')
            ->not->toContain('Features::passwordReset()')
            ->not->toContain('Features::botProtection()');
    } finally {
        unlink($configPath);
    }
});

it('selects the configured Eloquent model and supports explicit non-interactive selection', function (): void {
    $command = Artisan::all()['laranail::authkit-preset.install'];
    $reflection = new ReflectionClass(InstallCommand::class);
    $inputProperty = $reflection->getParentClass()->getProperty('input');
    $resolver = $reflection->getMethod('resolveAuthModel');

    config()->set('auth.providers', [
        'users' => [
            'driver' => 'eloquent',
            'model'  => User::class,
        ],
        'admins' => [
            'driver' => 'database',
            'table'  => 'admins',
        ],
    ]);

    $inputProperty->setValue($command, new ArrayInput([], $command->getDefinition()));
    $inputProperty->getValue($command)->setInteractive(false);

    expect($resolver->invoke($command, true, false))->toBe(User::class);

    $inputProperty->setValue($command, new ArrayInput([
        '--model' => User::class,
    ], $command->getDefinition()));
    $inputProperty->getValue($command)->setInteractive(false);

    expect($resolver->invoke($command, false, true))->toBe(User::class);

    // Email verification alone still needs the model configured so MustVerifyEmail can be added.
    $inputProperty->setValue($command, new ArrayInput([], $command->getDefinition()));
    $inputProperty->getValue($command)->setInteractive(false);

    expect($resolver->invoke($command, false, false, true))->toBe(User::class);
});

it('adds Sanctum and passkey support to a selected model only once', function (): void {
    $command = Artisan::all()['laranail::authkit-preset.install'];
    $reflection = new ReflectionClass(InstallCommand::class);
    $configurator = $reflection->getMethod('configureModelFile');
    $modelPath = tempnam(sys_get_temp_dir(), 'authkit-preset-model-');

    file_put_contents(
        $modelPath,
        <<<'PHP'
<?php

namespace Modules\Accounts\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
}
PHP
    );

    try {
        expect($configurator->invoke($command, $modelPath, 'User', true, true))->toBeTrue();

        $contents = file_get_contents($modelPath);

        expect($contents)
            ->toContain('use Laravel\\Sanctum\\HasApiTokens;')
            ->toContain('use Laravel\\Fortify\\Contracts\\PasskeyUser;')
            ->toContain('use Simtabi\\Laranail\\AuthKit\\PasskeyAuthenticatable;')
            ->toContain('class User extends Authenticatable implements PasskeyUser')
            ->toContain('    use HasApiTokens;')
            ->toContain('    use PasskeyAuthenticatable;');

        expect($configurator->invoke($command, $modelPath, 'User', true, true))->toBeTrue()
            ->and(mb_substr_count(file_get_contents($modelPath), 'use Laravel\\Sanctum\\HasApiTokens;'))->toBe(1)
            ->and(mb_substr_count(file_get_contents($modelPath), 'use PasskeyAuthenticatable;'))->toBe(1);
    } finally {
        unlink($modelPath);
    }
});

it('adds MustVerifyEmail to the selected model once while preserving existing imports and interfaces', function (): void {
    // Issue #91: --email-verification installed the feature but never added the interface
    // Laravel's SendEmailVerificationNotification listener checks for, leaving it silently inert.
    $command = Artisan::all()['laranail::authkit-preset.install'];
    $reflection = new ReflectionClass(InstallCommand::class);
    $configurator = $reflection->getMethod('configureModelFile');
    $modelPath = tempnam(sys_get_temp_dir(), 'authkit-preset-model-');

    file_put_contents(
        $modelPath,
        <<<'PHP'
<?php

namespace Modules\Accounts\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements ExistingInterface, AnotherInterface
{
    use HasApiTokens;

    use Notifiable;
}
PHP
    );

    try {
        expect($configurator->invoke($command, $modelPath, 'User', false, false, true))->toBeTrue();

        $contents = file_get_contents($modelPath);

        expect($contents)
            ->toContain('use Illuminate\\Contracts\\Auth\\MustVerifyEmail;')
            ->toContain('use Illuminate\\Notifications\\Notifiable;')
            ->toContain('use Laravel\\Sanctum\\HasApiTokens;')
            ->toContain('class User extends Authenticatable implements ExistingInterface, AnotherInterface, MustVerifyEmail')
            ->toContain('    use HasApiTokens;')
            ->toContain('    use Notifiable;');

        expect($configurator->invoke($command, $modelPath, 'User', false, false, true))->toBeTrue();

        $contentsAfterSecondRun = file_get_contents($modelPath);

        expect($contentsAfterSecondRun)->toBe($contents)
            ->and(mb_substr_count($contentsAfterSecondRun, 'use Illuminate\\Contracts\\Auth\\MustVerifyEmail;'))->toBe(1)
            ->and(mb_substr_count($contentsAfterSecondRun, 'MustVerifyEmail'))->toBe(2)
            ->and(mb_substr_count($contentsAfterSecondRun, 'class User extends'))->toBe(1);
    } finally {
        unlink($modelPath);
    }
});

it('names the MustVerifyEmail contract in full when the short name is already taken', function (): void {
    $command = Artisan::all()['laranail::authkit-preset.install'];
    $configurator = (new ReflectionClass(InstallCommand::class))->getMethod('configureModelFile');
    $modelPath = tempnam(sys_get_temp_dir(), 'authkit-preset-model-');

    file_put_contents($modelPath, "<?php\n\nnamespace App\\Models;\n\nuse Illuminate\\Auth\\MustVerifyEmail;\nuse Illuminate\\Foundation\\Auth\\User as Authenticatable;\n\nclass User extends Authenticatable\n{\n    use MustVerifyEmail;\n}\n");

    try {
        expect($configurator->invoke($command, $modelPath, 'User', false, false, true))->toBeTrue();

        $contents = file_get_contents($modelPath);

        expect($contents)
            ->not->toContain('use Illuminate\\Contracts\\Auth\\MustVerifyEmail;')
            ->toContain('implements \\Illuminate\\Contracts\\Auth\\MustVerifyEmail');

        expect($configurator->invoke($command, $modelPath, 'User', false, false, true))->toBeTrue()
            ->and(file_get_contents($modelPath))->toBe($contents);
    } finally {
        unlink($modelPath);
    }
});

it('adds the authkit-preset Blade source to app.css only once', function (): void {
    $command = Artisan::all()['laranail::authkit-preset.install'];
    $reflection = new ReflectionClass(InstallCommand::class);
    $configurator = $reflection->getMethod('configureTailwindSource');
    $cssPath = tempnam(sys_get_temp_dir(), 'authkit-preset-app-css-');

    file_put_contents(
        $cssPath,
        <<<'CSS'
@import 'tailwindcss';

@source '../../vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php';
@source '../../storage/framework/views/*.php';

@theme {
    --font-sans: ui-sans-serif;
}
CSS
    );

    try {
        expect($configurator->invoke($command, $cssPath))->toBeTrue();

        $contents = file_get_contents($cssPath);
        $source = "@source '../../vendor/laranail/*/resources/views/**/*.blade.php';";

        expect($contents)->toContain($source)
            ->toContain("@source '../../storage/framework/views/*.php';\n{$source}");

        expect($configurator->invoke($command, $cssPath))->toBeFalse()
            ->and(mb_substr_count(file_get_contents($cssPath), $source))->toBe(1);
    } finally {
        unlink($cssPath);
    }
});

it('installs the passkey browser client and app entrypoint idempotently', function (): void {
    $command = Artisan::all()['laranail::authkit-preset.install'];
    $reflection = new ReflectionClass(InstallCommand::class);
    $installer = $reflection->getMethod('installPasskeyFrontend');
    $directory = dirname(__DIR__, 2) . '/.tmp-passkey-frontend-' . uniqid();
    $packagePath = $directory . '/package.json';
    $appJsPath = $directory . '/resources/js/app.js';
    $passkeysJsPath = $directory . '/resources/js/passkeys.js';

    mkdir(dirname($appJsPath), 0755, true);
    file_put_contents($packagePath, "{\n    \"private\": true,\n    \"devDependencies\": {}\n}\n");
    file_put_contents($appJsPath, "import './bootstrap';\n");

    try {
        expect($installer->invoke($command, $packagePath, $appJsPath, $passkeysJsPath))->toBeTrue();

        $package = json_decode(file_get_contents($packagePath), true);
        $app = file_get_contents($appJsPath);
        $passkeys = file_get_contents($passkeysJsPath);

        expect($package['dependencies']['@laravel/passkeys'])->toBe('^0.2.0')
            ->and($app)->toContain("import './passkeys';")
            ->and($passkeys)->toContain("import { Passkeys } from '@laravel/passkeys';")
            ->and($passkeys)->toContain('Passkeys.verify')
            ->and($passkeys)->toContain('Passkeys.register');

        expect($installer->invoke($command, $packagePath, $appJsPath, $passkeysJsPath))->toBeFalse()
            ->and(mb_substr_count(file_get_contents($appJsPath), "import './passkeys';"))->toBe(1);
    } finally {
        unlink($packagePath);
        unlink($appJsPath);
        unlink($passkeysJsPath);
        rmdir(dirname($appJsPath));
        rmdir(dirname(dirname($appJsPath)));
        rmdir($directory);
    }
});

it('replaces an outdated passkey browser client with force and backs up the previous copy', function (): void {
    $command = Artisan::all()['laranail::authkit-preset.install'];
    $output = new BufferedOutput;
    $command->setOutput(new OutputStyle(new ArrayInput([]), $output));
    $reflection = new ReflectionClass(InstallCommand::class);
    $installer = $reflection->getMethod('installPasskeyFrontend');
    $directory = dirname(__DIR__, 2) . '/.tmp-passkey-frontend-' . uniqid();
    $packagePath = $directory . '/package.json';
    $appJsPath = $directory . '/resources/js/app.js';
    $passkeysJsPath = $directory . '/resources/js/passkeys.js';
    $outdated = "// outdated vulnerable client\nwindow.location = params.get('redirect');\n";
    $shipped = file_get_contents(dirname(__DIR__, 2) . '/resources/js/passkeys.js');

    mkdir(dirname($appJsPath), 0755, true);
    file_put_contents($packagePath, "{\n    \"private\": true,\n    \"dependencies\": {\"@laravel/passkeys\": \"^0.2.0\"}\n}\n");
    file_put_contents($appJsPath, "import './passkeys';\n");
    file_put_contents($passkeysJsPath, $outdated);

    try {
        expect($installer->invoke($command, $packagePath, $appJsPath, $passkeysJsPath, true))->toBeTrue()
            ->and(file_get_contents($passkeysJsPath))->toBe($shipped)
            ->and(file_get_contents($passkeysJsPath . '.bak'))->toBe($outdated)
            ->and($output->fetch())->toContain('Replaced the outdated passkey browser client')
            ->toContain($passkeysJsPath . '.bak');
    } finally {
        array_map('unlink', glob($directory . '/resources/js/*') ?: []);
        unlink($packagePath);
        rmdir(dirname($appJsPath));
        rmdir(dirname(dirname($appJsPath)));
        rmdir($directory);
    }
});

it('warns without replacing a differing passkey browser client unless force is requested', function (): void {
    $command = Artisan::all()['laranail::authkit-preset.install'];
    $output = new BufferedOutput;
    $command->setOutput(new OutputStyle(new ArrayInput([]), $output));
    $reflection = new ReflectionClass(InstallCommand::class);
    $installer = $reflection->getMethod('installPasskeyFrontend');
    $directory = dirname(__DIR__, 2) . '/.tmp-passkey-frontend-' . uniqid();
    $packagePath = $directory . '/package.json';
    $appJsPath = $directory . '/resources/js/app.js';
    $passkeysJsPath = $directory . '/resources/js/passkeys.js';
    $outdated = "// outdated vulnerable client\n";

    mkdir(dirname($appJsPath), 0755, true);
    file_put_contents($packagePath, "{\n    \"private\": true,\n    \"dependencies\": {\"@laravel/passkeys\": \"^0.2.0\"}\n}\n");
    file_put_contents($appJsPath, "import './passkeys';\n");
    file_put_contents($passkeysJsPath, $outdated);

    try {
        expect($installer->invoke($command, $packagePath, $appJsPath, $passkeysJsPath))->toBeFalse()
            ->and(file_get_contents($passkeysJsPath))->toBe($outdated)
            ->and(file_exists($passkeysJsPath . '.bak'))->toBeFalse()
            ->and($output->fetch())
            ->toContain('differs from the version shipped')
            ->toContain('--force');
    } finally {
        array_map('unlink', glob($directory . '/resources/js/*') ?: []);
        unlink($packagePath);
        rmdir(dirname($appJsPath));
        rmdir(dirname(dirname($appJsPath)));
        rmdir($directory);
    }
});

it('leaves an identical passkey browser client untouched without warning', function (): void {
    $command = Artisan::all()['laranail::authkit-preset.install'];
    $output = new BufferedOutput;
    $command->setOutput(new OutputStyle(new ArrayInput([]), $output));
    $reflection = new ReflectionClass(InstallCommand::class);
    $installer = $reflection->getMethod('installPasskeyFrontend');
    $directory = dirname(__DIR__, 2) . '/.tmp-passkey-frontend-' . uniqid();
    $packagePath = $directory . '/package.json';
    $appJsPath = $directory . '/resources/js/app.js';
    $passkeysJsPath = $directory . '/resources/js/passkeys.js';
    $shipped = file_get_contents(dirname(__DIR__, 2) . '/resources/js/passkeys.js');

    mkdir(dirname($appJsPath), 0755, true);
    file_put_contents($packagePath, "{\n    \"private\": true,\n    \"dependencies\": {\"@laravel/passkeys\": \"^0.2.0\"}\n}\n");
    file_put_contents($appJsPath, "import './passkeys';\n");
    file_put_contents($passkeysJsPath, $shipped);

    try {
        expect($installer->invoke($command, $packagePath, $appJsPath, $passkeysJsPath, true))->toBeFalse()
            ->and(file_get_contents($passkeysJsPath))->toBe($shipped)
            ->and(file_exists($passkeysJsPath . '.bak'))->toBeFalse()
            ->and($output->fetch())->toBe('');
    } finally {
        array_map('unlink', glob($directory . '/resources/js/*') ?: []);
        unlink($packagePath);
        rmdir(dirname($appJsPath));
        rmdir(dirname(dirname($appJsPath)));
        rmdir($directory);
    }
});

it('adds captcha environment variables to both env files without overwriting them', function (): void {
    $command = Artisan::all()['laranail::authkit-preset.install'];
    $reflection = new ReflectionClass(InstallCommand::class);
    $configurator = $reflection->getMethod('configureEnvironment');
    $envPath = tempnam(sys_get_temp_dir(), 'authkit-preset-env-');
    $envExamplePath = tempnam(sys_get_temp_dir(), 'authkit-preset-env-example-');

    file_put_contents($envPath, "APP_KEY=existing\nAUTHKIT_GOOGLE_CLIENT_ID=existing-client\nCAPTCHA_SITE_KEY=existing-site\n");
    file_put_contents($envExamplePath, "APP_KEY=\n");

    try {
        $configurator->invoke($command, true, $envPath, $envExamplePath);

        foreach ([$envPath, $envExamplePath] as $path) {
            $contents = file_get_contents($path);

            expect($contents)
                ->toContain('CAPTCHA_PROVIDER=turnstile')
                ->toContain('CAPTCHA_SITE_KEY=')
                ->toContain('CAPTCHA_SECRET_KEY=')
                ->not->toContain('AUTHKIT_PRESET_GUARD=')
                ->not->toContain('CAPTCHA_CREDENTIALS_FROM_DATABASE=');
        }

        expect(file_get_contents($envPath))
            ->toContain('AUTHKIT_GOOGLE_CLIENT_ID=existing-client')
            ->toContain('CAPTCHA_SITE_KEY=existing-site')
            ->and(mb_substr_count(file_get_contents($envPath), 'CAPTCHA_SITE_KEY='))->toBe(1);

        $configurator->invoke($command, true, $envPath, $envExamplePath);

        expect(mb_substr_count(file_get_contents($envPath), 'AUTHKIT_GOOGLE_CLIENT_ID='))->toBe(1)
            ->and(mb_substr_count(file_get_contents($envExamplePath), 'CAPTCHA_PROVIDER='))->toBe(1);
    } finally {
        unlink($envPath);
        unlink($envExamplePath);
    }
});

it('is idempotent when the model already implements the interface', function (): void {
    // addModelInterface() used to return implode('', $matches), which emits the full match plus
    // all three capture groups and so duplicated the class declaration on a second run, leaving
    // the application's User model a syntax error.
    $reflection = new ReflectionClass(InstallCommand::class);
    $method = $reflection->getMethod('addModelInterface');

    $source = <<<'PHP'
<?php

namespace App\Models;

class User extends Authenticatable implements PasskeyUser
{
    use HasApiTokens;
}
PHP;

    $once = $method->invoke(app(InstallCommand::class), $source, 'User', 'PasskeyUser');
    $twice = $method->invoke(app(InstallCommand::class), $once, 'User', 'PasskeyUser');

    expect($once)->toBe($source)
        ->and($twice)->toBe($source)
        ->and(mb_substr_count($twice, 'class User extends'))->toBe(1);
});

it('does not publish a migration the application already has', function (): void {
    // INST-06: vendor:publish stamps a fresh timestamp onto a migration destination on every run,
    // so a second install used to leave two files declaring the same table and `migrate` died with
    // "table personal_access_tokens already exists".
    $migrations = sys_get_temp_dir() . '/authkit-preset-migrations-' . bin2hex(random_bytes(4));
    mkdir($migrations, 0755, true);

    $reflection = new ReflectionClass(InstallCommand::class);
    $exists = $reflection->getMethod('migrationExists');
    $command = app(InstallCommand::class);

    try {
        expect($exists->invoke($command, 'create_passkeys_table', $migrations))->toBeFalse();

        touch($migrations . '/2026_08_14_000000_create_passkeys_table.php');

        expect($exists->invoke($command, 'create_passkeys_table', $migrations))->toBeTrue()
            ->and($exists->invoke($command, 'create_personal_access_tokens_table', $migrations))->toBeFalse();
    } finally {
        array_map('unlink', glob($migrations . '/*') ?: []);
        rmdir($migrations);
    }
});

it('treats a missing migrations directory as nothing published', function (): void {
    $reflection = new ReflectionClass(InstallCommand::class);
    $exists = $reflection->getMethod('migrationExists');

    expect($exists->invoke(app(InstallCommand::class), 'create_passkeys_table', '/nonexistent/path'))
        ->toBeFalse();
});
