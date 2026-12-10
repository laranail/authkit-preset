<?php

declare(strict_types=1);

namespace Tests\Feature\AuthKit;

use DOMXPath;
use DOMDocument;
use Tests\TestCase;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Illuminate\Auth\Notifications\ResetPassword;
use Simtabi\Laranail\AuthKit\Preset\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Services\TwoFactorAuthentication;

/**
 * Acceptance checks for the AuthKit sign-in pages, published by laranail/authkit-preset with
 * `php artisan vendor:publish --tag=laranail::authkit-preset-tests`.
 *
 * Each check uses this application's own routes, rendered pages, user model and configuration the
 * way a person would: it reads the form off the page and submits what the page asks for. A flow the
 * application has switched off is skipped, never failed. The breached-password lookup is faked, so
 * the suite makes no network call. The file is yours to edit; publishing again with --force
 * replaces it.
 */
class AuthKitAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // An empty answer from the range API means "not found in any breach".
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
    }

    public function test_a_user_signs_in_through_the_form_and_signs_out(): void
    {
        [$user, $password] = $this->userWithPassword();

        $this->signIn($user, $password)->assertRedirect(AuthPreset::afterLoginRedirect());
        $this->assertAuthenticatedAs($user);

        $this->requireFeature(Features::logout(), 'logout');
        $this->post(route(AuthPreset::routeName('logout')))->assertRedirect();
        $this->assertGuest();
    }

    public function test_a_wrong_password_signs_nobody_in(): void
    {
        [$user] = $this->userWithPassword();

        $this->signIn($user, Str::password(32))->assertSessionHasErrors();
        $this->assertGuest();
    }

    public function test_signing_out_takes_a_post_and_never_a_link(): void
    {
        $this->requireFeature(Features::logout(), 'logout');
        [$user, $password] = $this->userWithPassword();
        $this->signIn($user, $password);

        // A GET would let any page with an image tag sign the user out.
        $this->get(route(AuthPreset::routeName('logout')))->assertStatus(405);
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_reset_link_reaches_a_known_address_and_an_unknown_one_reads_the_same(): void
    {
        $this->requireFeature(Features::passwordReset(), 'password reset');
        Notification::fake();
        [$user] = $this->userWithPassword();
        $form = $this->formOn(route(AuthPreset::routeName('password.request')), 'email');

        $known = $this->submit($form, ['email' => $user->getAttribute('email')])->assertSessionHasNoErrors();
        $knownStatus = session('status');
        $unknown = $this->submit($form, ['email' => 'nobody-' . Str::lower(Str::random(12)) . '@example.com'])->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class);
        // Telling the two apart would tell anyone which addresses hold an account.
        $this->assertSame($known->headers->get('Location'), $unknown->headers->get('Location'));
        $this->assertSame($knownStatus, session('status'));
    }

    public function test_a_new_account_registers_through_the_form(): void
    {
        $this->requireFeature(Features::registration(), 'registration');

        if (config('laranail.authkit.registration.enabled', true) === false) {
            $this->markTestSkipped('Registration is closed in laranail.authkit.registration.enabled.');
        }

        $form = $this->formOn(route(AuthPreset::routeName('register')), 'password');
        $email = 'new-' . Str::lower(Str::random(12)) . '@example.com';
        $password = Str::password(32);
        $input = ['email' => $email, 'password' => $password];

        if (array_key_exists('name', $form['fields'])) {
            $input['name'] = 'Ama Owusu';
        }

        if (array_key_exists('password_confirmation', $form['fields'])) {
            $input['password_confirmation'] = $password;
        }

        $this->submit($form, $input)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertAuthenticated();
        $this->assertSame($email, auth()->user()?->getAttribute('email'));
    }

    public function test_an_enrolled_second_factor_holds_the_sign_in_until_it_is_answered(): void
    {
        $this->requireFeature(Features::twoFactorAuthentication(), 'two-factor authentication');
        [$user, $password] = $this->userWithPassword();

        if (! Schema::hasColumn($user->getTable(), 'two_factor_confirmed_at')) {
            $this->markTestSkipped('The users table has no two-factor columns; publish laranail::authkit-two-factor-migrations.');
        }

        $twoFactor = app(TwoFactorAuthentication::class);
        $secret = $twoFactor->begin($user)['secret'];
        $recoveryCodes = $twoFactor->confirm($user, (new Google2FA)->getCurrentOtp($secret));
        $this->assertNotEmpty($recoveryCodes, 'The factor could not be confirmed.');

        // The password alone must not sign in.
        $this->signIn($user, $password)->assertRedirect(route(AuthPreset::routeName('two-factor.challenge')));
        $this->assertGuest();

        // A recovery code answers the challenge, once.
        $form = $this->formOn(route(AuthPreset::routeName('two-factor.challenge')), 'code');
        $this->submit($form, ['code' => $recoveryCodes[0]])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    /** @return array{0: Model, 1: string} a saved user from the application's own factory, and its password */
    protected function userWithPassword(): array
    {
        $this->requireFeature(Features::login(), 'login');

        /** @var class-string<Model> $model */
        $model = config('auth.providers.users.model');
        $password = Str::password(32);

        if (! method_exists($model, 'factory')) {
            $this->markTestSkipped("{$model} has no factory to make a user with.");
        }

        return [$model::factory()->create(['password' => $password]), $password];
    }

    protected function signIn(Model $user, string $password): \Illuminate\Testing\TestResponse
    {
        $form = $this->formOn(route(AuthPreset::routeName('login')), 'password');
        $identifier = null;

        foreach (AuthKit::loginIdentifiers() as $column) {
            $value = $user->getAttribute($column);

            if (is_string($value) && $value !== '') {
                $identifier = $value;

                break;
            }
        }

        if ($identifier === null) {
            $this->markTestSkipped('The factory user has no value in any login identifier column.');
        }

        return $this->submit($form, [AuthKit::loginField() => $identifier, 'password' => $password]);
    }

    /**
     * The form on a page that holds an input of the given name: its action, method and fields.
     *
     * @return array{action: string, method: string, fields: array<string, string>}
     */
    protected function formOn(string $url, string $input): array
    {
        $html = (string) $this->get($url)->assertOk()->getContent();
        $previous = libxml_use_internal_errors(true);

        try {
            $document = new DOMDocument;
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $xpath = new DOMXPath($document);
        $form = $xpath->query('//form[.//input[@name="' . $input . '"]]')?->item(0);
        $this->assertInstanceOf(\DOMElement::class, $form, "No form on {$url} has an input named {$input}.");

        $fields = [];

        foreach ($xpath->query('.//input[@name]', $form) ?: [] as $field) {
            if ($field instanceof \DOMElement && ! in_array($field->getAttribute('type'), ['checkbox', 'radio'], true)) {
                $fields[$field->getAttribute('name')] = $field->getAttribute('value');
            }
        }

        return [
            'action' => $form->getAttribute('action'),
            'method' => strtolower($fields['_method'] ?? ($form->getAttribute('method') ?: 'get')),
            'fields' => $fields,
        ];
    }

    /** @param array{action: string, method: string, fields: array<string, string>} $form */
    protected function submit(array $form, array $input): \Illuminate\Testing\TestResponse
    {
        return $this->call(strtoupper($form['method']), $form['action'], [...$form['fields'], ...$input]);
    }

    protected function requireFeature(string $feature, string $label): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped("The {$label} feature is off in laranail.authkit-preset.features.");
        }
    }
}
