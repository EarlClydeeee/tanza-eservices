<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Barangay;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->name(), 'email' => fake()->unique()->safeEmail(), 'mobile' => '09171234567', 'password' => 'password'];
    }

    public function configure(): static
    {
        // Loads the columns that the database filled in.
        return $this->afterCreating(fn (User $user) => $user->refresh());
    }

    public function resident(bool $verified = true, bool $contact = true): static
    {
        return $this->afterCreating(function (User $user) use ($verified, $contact) {
            $user->forceFill(['email_verified_at' => $contact ? now() : null])->save();
            $resident = $user->resident()->create(['first_name' => 'Ana', 'last_name' => 'Santos', 'birth_date' => '1990-01-15', 'barangay_id' => Barangay::value('id'), 'street' => '1 Test Street', 'consented_at' => now(), 'consent_version' => 'test']);
            $resident->forceFill(['verified_at' => $verified ? now() : null])->save();
        });
    }

    public function staffOf(string $serviceSlug): static
    {
        return $this->state(fn () => ['role' => Role::Staff, 'office_id' => Service::where('slug', $serviceSlug)->value('office_id')]);
    }

    public function treasury(): static
    {
        return $this->state(['role' => Role::Treasury]);
    }

    public function admin(): static
    {
        return $this->state(['role' => Role::Admin]);
    }
}
