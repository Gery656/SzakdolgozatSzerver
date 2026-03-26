<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class EventSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (User::all() as $user) {
            for ($i=0; $i < fake()->numberBetween(1,5); $i++) {
                Event::factory()->for($user)->hasAttached(User::all()->random(),[],"mandatoryToUsers")->create();
            }
        }
    }
}
