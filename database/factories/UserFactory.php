<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\User;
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
            'name' => fake()->name(),
            'username' => fake()->unique()->regexify('[a-z]{6,12}'),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => Role::Staff,
            'is_active' => true,
            'must_change_password' => false,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * A staff user always works in a branch (AUT-04): unless a state below says
     * otherwise, each staff gets a new active branch. Admins get none.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user) {
            if (! $user->isAdmin() && $user->branches()->doesntExist()) {
                $user->branches()->attach(Branch::factory()->create());
            }
        });
    }

    /**
     * Assigns exactly these branches instead of the default one. They are
     * attached as factory children, which run before afterCreating, so the
     * default branch of configure() is never created.
     */
    public function forBranches(Branch ...$branches): static
    {
        if ($branches === []) {
            return $this->withoutBranch();
        }

        return $this->hasAttached(collect($branches), relationship: 'branches');
    }

    /** A staff user with no branch at all (rejected at login, AUT-04). */
    public function withoutBranch(): static
    {
        return $this->afterCreating(fn (User $user) => $user->branches()->detach());
    }

    public function canRecordCashMovements(): static
    {
        return $this->state(fn () => ['can_record_cash_movements' => true]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => Role::Admin,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function mustChangePassword(): static
    {
        return $this->state(fn (array $attributes) => [
            'must_change_password' => true,
        ]);
    }

    /**
     * Confirmed TOTP two-factor authentication with a known secret.
     */
    public function withTwoFactor(string $secret = 'JBSWY3DPEHPK3PXP'): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt($secret),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-one', 'recovery-code-two'])),
            'two_factor_confirmed_at' => now(),
        ]);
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
}
