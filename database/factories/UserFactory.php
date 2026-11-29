<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\IdentityAccess\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => strtolower(fake()->unique()->safeEmail()),
            'phone' => null,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password-de-test'),
            'status' => 'active',
            'remember_token' => Str::random(10),
        ];
    }

    public function withPhone(?string $phone = null): static
    {
        return $this->state(fn () => [
            'email' => null,
            'phone' => $phone ?? '+2376'.fake()->unique()->numerify('########'),
        ]);
    }

    public function disabled(): static
    {
        return $this->state(fn () => ['status' => 'disabled']);
    }
}
