<?php

namespace Database\Seeders;

use App\Models\BluetoothDevice;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class BluetoothDeviceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (User::all() as $user) {
            for ($i=0; $i < fake()->numberBetween(1,2); $i++) {
                BluetoothDevice::factory()->for($user)->create();
            }
        }
    }
}
