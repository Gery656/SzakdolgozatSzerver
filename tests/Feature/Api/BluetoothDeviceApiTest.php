<?php

namespace Tests\Feature\Api;

use App\Models\BluetoothDevice;
use App\Models\User;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

class BluetoothDeviceApiTest extends ApiTestCase
{
    private function createDevice(User $owner, array $attributes = []): BluetoothDevice
    {
        return BluetoothDevice::factory()->for($owner)->create($attributes);
    }

    private function deviceData(array $overrides = []): array
    {
        return [
            'deviceName' => 'Terem 101',
            'uuid' => Str::uuid()->toString(),
            'code' => 'TEREM101',
            ...$overrides,
        ];
    }

    // ---- index ----

    public function test_index_lists_only_own_devices(): void
    {
        $user = $this->actingAsUser();
        $own = $this->createDevice($user);
        $this->createDevice(User::factory()->create());

        $this->getJson('/api/bluetoothDevices')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $own->id);
    }

    // ---- store ----

    public function test_user_can_register_device(): void
    {
        $user = $this->actingAsUser();
        $data = $this->deviceData();

        $this->postJson('/api/bluetoothDevices', $data)
            ->assertCreated()
            ->assertJsonPath('code', 'TEREM101')
            ->assertJsonPath('user_id', $user->id);

        $this->assertDatabaseHas('bluetooth_devices', [...$data, 'user_id' => $user->id]);
    }

    public static function invalidDevices(): array
    {
        return [
            'missing name' => [['deviceName' => null], 'deviceName'],
            'name too long' => [['deviceName' => str_repeat('a', 21)], 'deviceName'],
            'missing uuid' => [['uuid' => null], 'uuid'],
            'invalid uuid' => [['uuid' => 'not-a-uuid'], 'uuid'],
            'missing code' => [['code' => null], 'code'],
            'code too long' => [['code' => str_repeat('a', 21)], 'code'],
        ];
    }

    #[DataProvider('invalidDevices')]
    public function test_store_validation(array $overrides, string $errorField): void
    {
        $this->actingAsUser();

        $this->postJson('/api/bluetoothDevices', $this->deviceData($overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errorField);
    }

    public function test_code_must_be_unique_across_all_users(): void
    {
        $this->createDevice(User::factory()->create(), ['code' => 'TEREM101']);
        $this->actingAsUser();

        $this->postJson('/api/bluetoothDevices', $this->deviceData())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
    }

    // ---- show ----

    public function test_user_can_view_own_device(): void
    {
        $device = $this->createDevice($this->actingAsUser());

        $this->getJson("/api/bluetoothDevices/{$device->id}")
            ->assertOk()
            ->assertJsonPath('id', $device->id);
    }

    public function test_cannot_view_other_users_device(): void
    {
        $this->actingAsUser();
        $foreign = $this->createDevice(User::factory()->create());

        $this->getJson("/api/bluetoothDevices/{$foreign->id}")->assertNotFound();
    }

    public function test_show_rejects_non_integer_id(): void
    {
        $this->actingAsUser();

        $this->getJson('/api/bluetoothDevices/abc')->assertUnprocessable();
    }

    // ---- update ----

    public function test_user_can_update_single_field(): void
    {
        $device = $this->createDevice($this->actingAsUser());

        $this->postJson("/api/bluetoothDevices/{$device->id}", ['deviceName' => 'Új név'])
            ->assertStatus(201)
            ->assertJsonPath('deviceName', 'Új név')
            ->assertJsonPath('code', $device->code)
            ->assertJsonPath('uuid', $device->uuid);
    }

    public function test_update_can_keep_its_own_code(): void
    {
        $device = $this->createDevice($this->actingAsUser());

        $this->postJson("/api/bluetoothDevices/{$device->id}", ['code' => $device->code])
            ->assertStatus(201);
    }

    public function test_update_rejects_code_used_by_another_device(): void
    {
        $this->createDevice(User::factory()->create(), ['code' => 'FOGLALT']);
        $device = $this->createDevice($this->actingAsUser());

        $this->postJson("/api/bluetoothDevices/{$device->id}", ['code' => 'FOGLALT'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
    }

    public function test_update_requires_at_least_one_field(): void
    {
        $device = $this->createDevice($this->actingAsUser());

        $this->postJson("/api/bluetoothDevices/{$device->id}", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('deviceName');
    }

    public function test_update_rejects_invalid_uuid(): void
    {
        $device = $this->createDevice($this->actingAsUser());

        $this->postJson("/api/bluetoothDevices/{$device->id}", ['uuid' => 'not-a-uuid'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('uuid');
    }

    public function test_cannot_update_other_users_device(): void
    {
        $this->actingAsUser();
        $foreign = $this->createDevice(User::factory()->create());

        $this->postJson("/api/bluetoothDevices/{$foreign->id}", ['deviceName' => 'Feltört'])->assertNotFound();
    }

    // ---- destroy ----

    public function test_user_can_delete_device_and_catalogs_keep_existing(): void
    {
        $user = $this->actingAsUser();
        $device = $this->createDevice($user);
        $catalog = $this->createCatalog($this->createEvent($user), [
            'type' => 'bluetooth',
            'signUpCode' => null,
            'bluetooth_device_id' => $device->id,
        ]);

        $this->deleteJson("/api/bluetoothDevices/{$device->id}")->assertOk();

        $this->assertModelMissing($device);
        $this->assertModelExists($catalog);
        $this->assertNull($catalog->fresh()->bluetooth_device_id);
    }

    public function test_cannot_delete_other_users_device(): void
    {
        $this->actingAsUser();
        $foreign = $this->createDevice(User::factory()->create());

        $this->deleteJson("/api/bluetoothDevices/{$foreign->id}")->assertNotFound();

        $this->assertModelExists($foreign);
    }
}
