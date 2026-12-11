<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Partner>
 */
class PartnerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->afterCreating(fn (User $user) => $user->assignRole(Role::Partner->value)),
            'name' => fake()->company(),
            'code' => Partner::generateCode(),
            'commission_percent' => Partner::DEFAULT_COMMISSION_PERCENT,
            'max_trial_months' => 3,
            'min_monthly_fee' => null,
            'status' => 'active',
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => 'inactive']);
    }
}
