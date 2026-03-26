<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\BluetoothDevice>
 */
class BluetoothDeviceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'deviceName' => fake()->sentence(fake()->numberBetween(1,3)),
            'uuid' => fake()->uuid(),
            'code' => fake()->unique()->word(),
        ];
    }
}
