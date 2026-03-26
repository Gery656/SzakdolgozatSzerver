<?php

namespace Database\Seeders;

use App\Models\Catalog;
use App\Models\Event;
use App\Models\User;
use Database\Factories\CatalogFactory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Testing\Fakes\Fake;

use function Symfony\Component\Clock\now;

class CatalogSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (Event::all() as $event) {
            for ($i=0; $i < fake()->numberBetween(2,5); $i++) {
                $signedUpUsers = User::all()
                                ->where('id','!=',$event->user->id)
                                ->random(fake()->numberBetween(3,User::count()-1));

                $newCatalog = Catalog::factory()->for($event)->hasAttached($signedUpUsers)->create();

                if ($newCatalog->type==='bluetooth') {
                    $newCatalog->bluetooth_device_id = $event->user->bluetoothDevices->random()->id;
                    $newCatalog->update();
                }
            }
        }
    }
}
