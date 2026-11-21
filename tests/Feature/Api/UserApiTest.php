<?php

namespace Tests\Feature\Api;

use App\Models\BluetoothDevice;
use App\Models\User;

class UserApiTest extends ApiTestCase
{
    // ---- /user ----

    public function test_returns_authenticated_user(): void
    {
        $user = $this->actingAsUser();

        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('email', $user->email)
            ->assertJsonMissingPath('password')
            ->assertJsonMissingPath('remember_token');
    }

    // ---- /resources ----

    public function test_resources_return_full_tree_of_own_data(): void
    {
        $user = $this->actingAsUser();
        $device = BluetoothDevice::factory()->for($user)->create();
        $event = $this->createEvent($user);
        $mandatory = User::factory()->create();
        $event->mandatoryToUsers()->attach($mandatory);
        $catalog = $this->createCatalog($event);
        $student = User::factory()->create();
        $catalog->users()->attach($student);
        $this->createEvent(User::factory()->create());

        $this->getJson('/api/resources')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonMissingPath('user.password')
            ->assertJsonMissingPath('user.events')
            ->assertJsonCount(1, 'user.bluetooth_devices')
            ->assertJsonPath('user.bluetooth_devices.0.code', $device->code)
            ->assertJsonCount(1, 'events')
            ->assertJsonPath('events.0.id', $event->id)
            ->assertJsonPath('events.0.mandatoryTo.0.email', $mandatory->email)
            ->assertJsonPath('events.0.catalogs.0.id', $catalog->id)
            ->assertJsonPath('events.0.catalogs.0.signedUp.0.identifier', $student->identifier)
            ->assertJsonStructure([
                'events' => [['catalogs' => [['signedUp' => [['name', 'email', 'identifier', 'time']]]]]],
            ]);
    }

    public function test_resources_for_user_without_data(): void
    {
        $this->actingAsUser();

        $this->getJson('/api/resources')
            ->assertOk()
            ->assertJsonPath('events', [])
            ->assertJsonPath('user.bluetooth_devices', []);
    }

    // ---- /user/mandatory/catalogs ----

    public function test_mandatory_catalogs_lists_only_active_unsigned_catalogs(): void
    {
        $student = $this->actingAsUser();
        $teacher = User::factory()->create();
        $event = $this->createEvent($teacher);
        $event->mandatoryToUsers()->attach($student);

        $active = $this->createCatalog($event);
        $this->createExpiredCatalog($event);
        $this->createCatalog($event)->users()->attach($student);
        $this->createCatalog($this->createEvent($teacher)); // event not mandatory for the student

        $this->getJson('/api/user/mandatory/catalogs')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $active->id)
            ->assertJsonPath('0.BLEIdentifier', null)
            ->assertJsonMissingPath('0.signUpCode')
            ->assertJsonMissingPath('0.latitude')
            ->assertJsonMissingPath('0.qrFileName');
    }

    public function test_mandatory_bluetooth_catalog_exposes_device_code(): void
    {
        $student = $this->actingAsUser();
        $teacher = User::factory()->create();
        $device = BluetoothDevice::factory()->for($teacher)->create();
        $event = $this->createEvent($teacher);
        $event->mandatoryToUsers()->attach($student);
        $this->createCatalog($event, ['type' => 'bluetooth', 'signUpCode' => null, 'bluetooth_device_id' => $device->id]);

        $this->getJson('/api/user/mandatory/catalogs')
            ->assertOk()
            ->assertJsonPath('0.BLEIdentifier', $device->code)
            ->assertJsonMissingPath('0.bluetooth_device_id');
    }

    public function test_mandatory_catalogs_empty_when_not_assigned(): void
    {
        $this->actingAsUser();
        $this->createCatalog($this->createEvent(User::factory()->create()));

        $this->getJson('/api/user/mandatory/catalogs')
            ->assertOk()
            ->assertExactJson([]);
    }
}
