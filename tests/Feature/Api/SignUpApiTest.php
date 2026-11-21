<?php

namespace Tests\Feature\Api;

use App\Models\BluetoothDevice;
use App\Models\Event;
use App\Models\User;

class SignUpApiTest extends ApiTestCase
{
    private User $student;
    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->event = $this->createEvent(User::factory()->create());
        $this->student = $this->actingAsUser();
    }

    public function test_student_can_sign_up_with_code(): void
    {
        $catalog = $this->createCatalog($this->event, ['signUpCode' => 'ABC123']);

        $this->postJson('/api/signup', ['code' => 'ABC123'])
            ->assertOk()
            ->assertExactJson(['eventName' => $this->event->name, 'catalogName' => $catalog->name]);

        $this->assertDatabaseHas('catalog_user', ['catalog_id' => $catalog->id, 'user_id' => $this->student->id]);
    }

    public function test_student_can_sign_up_to_nfc_catalog(): void
    {
        $code = str_repeat('A1', 10);
        $catalog = $this->createCatalog($this->event, ['type' => 'nfc', 'signUpCode' => $code]);

        $this->postJson('/api/signup', ['code' => $code])->assertOk();

        $this->assertDatabaseHas('catalog_user', ['catalog_id' => $catalog->id, 'user_id' => $this->student->id]);
    }

    public function test_code_is_required(): void
    {
        $this->postJson('/api/signup', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
    }

    public function test_unknown_code_fails(): void
    {
        $this->postJson('/api/signup', ['code' => 'NINCS1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->assertDatabaseCount('catalog_user', 0);
    }

    public function test_code_of_finished_catalog_fails(): void
    {
        $this->createExpiredCatalog($this->event, ['signUpCode' => 'ABC123']);

        $this->postJson('/api/signup', ['code' => 'ABC123'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->assertDatabaseCount('catalog_user', 0);
    }

    public function test_reused_code_signs_up_to_the_active_catalog(): void
    {
        $old = $this->createExpiredCatalog($this->event, ['signUpCode' => 'ABC123']);
        $active = $this->createCatalog($this->event, ['signUpCode' => 'ABC123']);

        $this->postJson('/api/signup', ['code' => 'ABC123'])->assertOk();

        $this->assertDatabaseHas('catalog_user', ['catalog_id' => $active->id, 'user_id' => $this->student->id]);
        $this->assertDatabaseMissing('catalog_user', ['catalog_id' => $old->id]);
    }

    public function test_cannot_sign_up_twice(): void
    {
        $catalog = $this->createCatalog($this->event, ['signUpCode' => 'ABC123']);
        $catalog->users()->attach($this->student);

        $this->postJson('/api/signup', ['code' => 'ABC123'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'Már jelentkezett!');

        $this->assertDatabaseCount('catalog_user', 1);
    }

    public function test_bluetooth_catalog_cannot_be_used_with_code_route(): void
    {
        $device = BluetoothDevice::factory()->for($this->event->user)->create();
        $this->createCatalog($this->event, ['type' => 'bluetooth', 'signUpCode' => 'BLE123', 'bluetooth_device_id' => $device->id]);

        $this->postJson('/api/signup', ['code' => 'BLE123'])->assertNotFound();

        $this->assertDatabaseCount('catalog_user', 0);
    }

    // ---- GPS ----

    public function test_gps_catalog_requires_coordinates(): void
    {
        $this->createCatalog($this->event, ['signUpCode' => 'ABC123', ...$this->gpsAttributes()]);

        $this->postJson('/api/signup', ['code' => 'ABC123'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->assertDatabaseCount('catalog_user', 0);
    }

    public function test_gps_catalog_rejects_far_location(): void
    {
        $this->createCatalog($this->event, ['signUpCode' => 'ABC123', ...$this->gpsAttributes()]);

        $this->postJson('/api/signup', ['code' => 'ABC123', 'latitude' => self::LAT + 1, 'longitude' => self::LNG])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('location');

        $this->assertDatabaseCount('catalog_user', 0);
    }

    public function test_gps_catalog_accepts_nearby_location(): void
    {
        $catalog = $this->createCatalog($this->event, ['signUpCode' => 'ABC123', ...$this->gpsAttributes()]);

        // ~11 m north of the catalog location
        $this->postJson('/api/signup', ['code' => 'ABC123', 'latitude' => self::LAT + 0.0001, 'longitude' => self::LNG])
            ->assertOk();

        $this->assertDatabaseHas('catalog_user', ['catalog_id' => $catalog->id, 'user_id' => $this->student->id]);
    }

    public function test_coordinates_must_be_in_range(): void
    {
        $this->postJson('/api/signup', ['code' => 'ABC123', 'latitude' => 91, 'longitude' => 181])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude', 'longitude']);
    }
}
