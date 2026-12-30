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
            // Only 3, 6 and 8: the pages show this number, and tests look for sums and secrets like 345 on them.
            'mobile' => '+88017'.fake()->unique()->regexify('[368]{8}'),
            'mobile_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'district' => 'dhaka',
            'upazila' => 'ঢাকা উত্তর সিটি কর্পোরেশন',
            'remember_token' => Str::random(10),
            // Said at sign-up to be 18 or older (M26.04, batch 49).
            'age_asked_at' => now(),
        ];
    }

    /** Somebody from before the question, or whose account the owner made: never asked about the age (M26.04). */
    public function ageNotAsked(): static
    {
        return $this->state(fn (array $attributes) => ['age_asked_at' => null]);
    }

    /** The number has not been proved with a one-time code yet. */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => ['mobile_verified_at' => null]);
    }
}
