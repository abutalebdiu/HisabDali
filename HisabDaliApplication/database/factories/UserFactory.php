<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Users sign in with a mobile number (+8801XXXXXXXXX) and a password.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            // 017 followed by 8 random digits, stored the way the forms store it.
            'mobile' => '+88017'.fake()->unique()->numerify('########'),
            'mobile_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'district' => 'dhaka',
            'upazila' => 'ঢাকা উত্তর সিটি কর্পোরেশন',
            'remember_token' => Str::random(10),
        ];
    }

    /** The number has not been proved with a one-time code yet. */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => ['mobile_verified_at' => null]);
    }
}
