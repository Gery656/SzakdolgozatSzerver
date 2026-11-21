<?php

namespace Tests\Feature\Api;

use App\Models\BluetoothDevice;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Str;

class SignUpBluetoothApiTest extends ApiTestCase
{
    private const URI = '/api/signup/bluetooth';

    private User $student;
    private Event $event;
    private BluetoothDevice $device;

    protected function setUp(): void
    {
        parent::setUp();

        $teacher = User::factory()->create();
        $this->event = $this->createEvent($teacher);
        $this->device = BluetoothDevice::factory()->for($teacher)->create(['code' => 'TEREM101']);
        $this->student = $this->actingAsUser();
    }

    private function createBluetoothCatalog(array $attributes = [], bool $expired = false)
    {
        $attributes = ['type' => 'bluetooth', 'signUpCode' => null, 'bluetooth_device_id' => $this->device->id, ...$attributes];

        return $expired
            ? $this->createExpiredCatalog($this->event, $attributes)
            : $this->createCatalog($this->event, $attributes);
    }

    private function signUpData(array $overrides = []): array
    {
        return [
            'bluetoothDeviceIdentifier' => 'TEREM101',
            'uuids' => [Str::uuid()->toString(), $this->device->uuid],
            ...$overrides,
        ];
    }

    public function test_student_can_sign_up_with_bluetooth(): void
    {
        $catalog = $this->createBluetoothCatalog();

        $this->postJson(self::URI, $this->signUpData())
            ->assertOk()
            ->assertExactJson(['eventName' => $this->event->name, 'catalogName' => $catalog->name]);

        $this->assertDatabaseHas('catalog_user', ['catalog_id' => $catalog->id, 'user_id' => $this->student->id]);
    }

    public function test_validation(): void
    {
        $this->postJson(self::URI, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['bluetoothDeviceIdentifier', 'uuids']);

        $this->postJson(self::URI, $this->signUpData(['uuids' => ['not-a-uuid']]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('uuids.0');

        $this->postJson(self::URI, $this->signUpData(['bluetoothDeviceIdentifier' => str_repeat('a', 21)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('bluetoothDeviceIdentifier');
    }

    public function test_unknown_device_fails(): void
    {
        $this->createBluetoothCatalog();

        $this->postJson(self::URI, $this->signUpData(['bluetoothDeviceIdentifier' => 'NINCS']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('bluetoothDeviceIdentifier');

        $this->assertDatabaseCount('catalog_user', 0);
    }

    public function test_device_signal_not_detected_fails(): void
    {
        $this->createBluetoothCatalog();

        $this->postJson(self::URI, $this->signUpData(['uuids' => [Str::uuid()->toString()]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('bluetoothDeviceIdentifier');

        $this->assertDatabaseCount('catalog_user', 0);
    }

    public function test_device_without_active_catalog_fails(): void
    {
        $this->createBluetoothCatalog(expired: true);

        $this->postJson(self::URI, $this->signUpData())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('bluetoothDeviceIdentifier');

        $this->assertDatabaseCount('catalog_user', 0);
    }

    public function test_cannot_sign_up_twice(): void
    {
        $catalog = $this->createBluetoothCatalog();
        $catalog->users()->attach($this->student);

        $this->postJson(self::URI, $this->signUpData())
            ->assertUnprocessable()
            ->assertJsonPath('errors.bluetoothDeviceIdentifier.0', 'Már jelentkezett!');

        $this->assertDatabaseCount('catalog_user', 1);
    }

    // ---- GPS ----

    public function test_gps_catalog_requires_coordinates(): void
    {
        $this->createBluetoothCatalog($this->gpsAttributes());

        $this->postJson(self::URI, $this->signUpData())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('location');
    }

    public function test_gps_catalog_rejects_far_location(): void
    {
        $this->createBluetoothCatalog($this->gpsAttributes());

        $this->postJson(self::URI, $this->signUpData(['latitude' => self::LAT + 1, 'longitude' => self::LNG]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('location');

        $this->assertDatabaseCount('catalog_user', 0);
    }

    public function test_gps_catalog_accepts_nearby_location(): void
    {
        $catalog = $this->createBluetoothCatalog($this->gpsAttributes());

        $this->postJson(self::URI, $this->signUpData(['latitude' => self::LAT, 'longitude' => self::LNG]))
            ->assertOk();

        $this->assertDatabaseHas('catalog_user', ['catalog_id' => $catalog->id, 'user_id' => $this->student->id]);
    }
}
