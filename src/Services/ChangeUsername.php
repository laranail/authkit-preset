<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Services;

use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Simtabi\Laranail\Username\UsernameManager;
use Simtabi\Laranail\AuthKit\Events\UsernameChanged;
use Simtabi\Laranail\Username\Rules\UsernameIsAvailable;
use Illuminate\Contracts\Validation\Factory as Validator;
use Simtabi\Laranail\Username\Rules\UsernameMatchesProfile;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;
use Simtabi\Laranail\AuthKit\Contracts\UsernameHistoryInterface;
use Simtabi\Laranail\Username\Availability\UsernameAvailability;

/**
 * A username change from the account page.
 *
 * With laranail/username installed its policies and reservations are checked first. An account
 * with a `name` column then goes through the application's profile action, which is AuthKit's and
 * applies the history and cooldown rules. An account with split names cannot, because that action
 * writes `name`, so the same rules are applied here through AuthKit's own history contract.
 */
final readonly class ChangeUsername
{
    private const string BAG = 'updateProfileInformation';

    public function __construct(
        private Container $container,
        private Validator $validator,
        private Dispatcher $events,
        private UsernameHistoryInterface $history,
        private UpdatesUserProfileInformation $updater,
    ) {}

    /**
     * @param Authenticatable&Model $user
     * @param list<string> $nameColumns
     */
    public function execute(Model $user, string $username, array $nameColumns): void
    {
        $previous = $user->getAttribute('username');

        if ($username === $previous) {
            return;
        }

        $this->check($username, ['required', 'string', 'max:255', Rule::unique($user->getTable())->ignore($user->getKey()), ...$this->packageRules($user)]);

        if ($nameColumns === ['name']) {
            // @phpstan-ignore argument.type (Fortify's docblock names Foundation's User; the action takes any Eloquent account)
            $this->updater->update($user, [
                'name'     => $user->getAttribute('name'),
                'email'    => $user->getAttribute('email'),
                'username' => $username,
            ]);

            return;
        }

        $this->assertMayChange($user, $username);
        $changedAt = CarbonImmutable::now();

        $user->getConnection()->transaction(function () use ($user, $username, $previous, $changedAt): void {
            if (is_string($previous) && trim($previous) !== '') {
                $this->history->remember($user, $previous);
            }

            $attributes = ['username' => $username];

            // The column is there only when the application published AuthKit's username migration.
            if (array_key_exists('username_set_at', $user->getAttributes())) {
                $attributes['username_set_at'] = $changedAt;
            }

            $user->forceFill($attributes)->save();
        });

        $this->events->dispatch(new UsernameChanged($user::class, (string) $user->getAuthIdentifier(), $changedAt->toIso8601String()));
    }

    /** @param list<mixed> $rules */
    private function check(string $username, array $rules): void
    {
        try {
            $this->validator->make(['username' => $username], ['username' => $rules])->validate();
        } catch (ValidationException $exception) {
            throw $exception->errorBag(self::BAG);
        }
    }

    /** @param Authenticatable&Model $user */
    private function assertMayChange(Model $user, string $username): void
    {
        if (($rule = $this->history->rule($user)) !== null) {
            $this->check($username, [$rule]);
        }

        if (($allowedAt = $this->history->changeAllowedAt($user)) !== null) {
            throw ValidationException::withMessages([
                'username' => [__('laranail/authkit::messages.username_change_too_soon', ['date' => $allowedAt->diffForHumans()])],
            ])->errorBag(self::BAG);
        }
    }

    /**
     * laranail/username's rules, when that optional package is installed and loaded.
     *
     * @param Authenticatable&Model $user
     *
     * @return list<object>
     */
    private function packageRules(Model $user): array
    {
        if (! class_exists(UsernameManager::class) || ! $this->container->bound(UsernameAvailability::class)) {
            return [];
        }

        return [
            new UsernameMatchesProfile($this->container->make(UsernameManager::class), for: $user),
            new UsernameIsAvailable($this->container->make(UsernameAvailability::class), $user),
        ];
    }
}
