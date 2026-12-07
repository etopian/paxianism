<?php

namespace Database\Factories;

use App\Actions\Personas\CreatePersona;
use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use App\Support\StorageQuota;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // UNIQUE: the name is the seed of the account's username
            // and of its default persona's name. Two accounts with the
            // same name produced the same username and the same
            // persona name, which broke the prefix searches (the
            // "search users" and the "search personas" assertions
            // found the wrong row).
            'name' => fake()->unique()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            // Eloquent does NOT read the column defaults back after
            // an INSERT, so the default limit has to be spelled out
            // here (see `App\Support\StorageQuota`).
            'storage_limit_seconds' => StorageQuota::DEFAULT_LIMIT_SECONDS,
        ];
    }

    /**
     * Configure the model factory.
     */
    public function configure(): static
    {
        return $this->afterCreating(function ($user) {
            $team = Team::factory()->personal()->create([
                'name' => $user->name."'s Team",
            ]);

            $team->members()->attach($user, [
                'role' => TeamRole::Owner->value,
            ]);

            $user->switchTeam($team);

            // Every account gets a DEFAULT PERSONA, exactly like
            // registration does (`CreateNewUser`). Tests that need a
            // second identity add one with
            // `Persona::factory()->forUser($user)->create()`.
            (new CreatePersona)->handle($user, ['name' => $user->name], makeDefault: true);
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
