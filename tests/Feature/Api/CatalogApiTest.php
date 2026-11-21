<?php

namespace Tests\Feature\Api;

use App\Models\BluetoothDevice;
use App\Models\Catalog;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

class CatalogApiTest extends ApiTestCase
{
    private User $user;
    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsUser();
        $this->event = $this->createEvent($this->user);
    }

    private function url(string $suffix = '', ?Event $event = null): string
    {
        return '/api/events/'.($event ?? $this->event)->id.'/catalogs'.$suffix;
    }

    private function catalogData(array $overrides = []): array
    {
        return [
            'name' => '1. óra',
            'lengthInMin' => 45,
            'type' => 'code',
            'isGPSNeeded' => false,
            ...$overrides,
        ];
    }

    private function foreignEvent(): Event
    {
        return $this->createEvent(User::factory()->create());
    }

    // ---- index ----

    public function test_index_lists_catalogs_of_event(): void
    {
        $catalog = $this->createCatalog($this->event);
        $this->createCatalog($this->createEvent($this->user));

        $this->getJson($this->url())
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $catalog->id);
    }

    public function test_index_of_other_users_event_returns_404(): void
    {
        $this->getJson($this->url('', $this->foreignEvent()))->assertNotFound();
    }

    // ---- store ----

    public function test_create_code_catalog(): void
    {
        $response = $this->postJson($this->url('/create'), $this->catalogData())
            ->assertCreated()
            ->assertJsonPath('type', 'code')
            ->assertJsonPath('event_id', $this->event->id)
            ->assertJsonPath('bluetooth_device_id', null)
            ->assertJsonPath('qrURL', null);

        $this->assertMatchesRegularExpression('/^[A-Z0-9]{6}$/', $response->json('signUpCode'));
        $this->assertDatabaseHas('catalogs', ['event_id' => $this->event->id, 'name' => '1. óra', 'lengthInMin' => 45]);
    }

    public function test_create_nfc_catalog_has_long_code(): void
    {
        $response = $this->postJson($this->url('/create'), $this->catalogData(['type' => 'nfc']))
            ->assertCreated()
            ->assertJsonPath('qrURL', null);

        $this->assertMatchesRegularExpression('/^[A-Z0-9]{20}$/', $response->json('signUpCode'));
    }

    public function test_create_qr_catalog_stores_qr_image(): void
    {
        $response = $this->postJson($this->url('/create'), $this->catalogData(['type' => 'qr']))
            ->assertCreated();

        $this->assertMatchesRegularExpression('/^[A-Z0-9]{20}$/', $response->json('signUpCode'));
        $this->assertNotNull($response->json('qrURL'));
        Storage::disk('public')->assertExists($response->json('qrFileName'));
    }

    public function test_create_catalog_with_gps_stores_coordinates(): void
    {
        $response = $this->postJson($this->url('/create'), $this->catalogData([
            'isGPSNeeded' => true, 'latitude' => self::LAT, 'longitude' => self::LNG,
        ]))->assertCreated();

        $catalog = Catalog::find($response->json('id'));
        $this->assertEqualsWithDelta(self::LAT, (float) $catalog->latitude, 0.0001);
        $this->assertEqualsWithDelta(self::LNG, (float) $catalog->longitude, 0.0001);
    }

    public function test_create_catalog_with_gps_requires_coordinates(): void
    {
        $this->postJson($this->url('/create'), $this->catalogData(['isGPSNeeded' => true]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude', 'longitude']);
    }

    public function test_coordinates_are_ignored_without_gps(): void
    {
        $response = $this->postJson($this->url('/create'), $this->catalogData([
            'latitude' => self::LAT, 'longitude' => self::LNG,
        ]))->assertCreated();

        $catalog = Catalog::find($response->json('id'));
        $this->assertNull($catalog->latitude);
        $this->assertNull($catalog->longitude);
    }

    public function test_create_bluetooth_catalog_with_own_device(): void
    {
        $device = BluetoothDevice::factory()->for($this->user)->create();

        $this->postJson($this->url('/create'), $this->catalogData([
            'type' => 'bluetooth', 'bluetooth_device_id' => $device->id,
        ]))
            ->assertCreated()
            ->assertJsonPath('bluetooth_device_id', $device->id)
            ->assertJsonPath('signUpCode', null);
    }

    public function test_create_bluetooth_catalog_requires_device(): void
    {
        $this->postJson($this->url('/create'), $this->catalogData(['type' => 'bluetooth']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('bluetooth_device_id');
    }

    public function test_cannot_create_bluetooth_catalog_with_other_users_device(): void
    {
        $foreignDevice = BluetoothDevice::factory()->for(User::factory()->create())->create();

        $this->postJson($this->url('/create'), $this->catalogData([
            'type' => 'bluetooth', 'bluetooth_device_id' => $foreignDevice->id,
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('bluetooth_device_id');

        $this->assertDatabaseCount('catalogs', 0);
    }

    public function test_cannot_use_device_that_is_in_use_by_an_active_catalog(): void
    {
        $device = BluetoothDevice::factory()->for($this->user)->create();
        $this->createCatalog($this->event, ['type' => 'bluetooth', 'signUpCode' => null, 'bluetooth_device_id' => $device->id]);

        $this->postJson($this->url('/create'), $this->catalogData([
            'type' => 'bluetooth', 'bluetooth_device_id' => $device->id,
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.bluetooth_device_id.0', 'This bluetooth device is in use.');
    }

    public function test_device_of_finished_catalog_can_be_reused(): void
    {
        $device = BluetoothDevice::factory()->for($this->user)->create();
        $this->createExpiredCatalog($this->event, ['type' => 'bluetooth', 'signUpCode' => null, 'bluetooth_device_id' => $device->id]);

        $this->postJson($this->url('/create'), $this->catalogData([
            'type' => 'bluetooth', 'bluetooth_device_id' => $device->id,
        ]))->assertCreated();
    }

    public function test_device_id_is_dropped_for_non_bluetooth_catalog(): void
    {
        $device = BluetoothDevice::factory()->for($this->user)->create();

        $this->postJson($this->url('/create'), $this->catalogData(['bluetooth_device_id' => $device->id]))
            ->assertCreated()
            ->assertJsonPath('bluetooth_device_id', null);
    }

    public static function invalidCatalogs(): array
    {
        return [
            'missing name' => [['name' => null], 'name'],
            'name too long' => [['name' => str_repeat('a', 31)], 'name'],
            'missing length' => [['lengthInMin' => null], 'lengthInMin'],
            'length zero' => [['lengthInMin' => 0], 'lengthInMin'],
            'length over 180' => [['lengthInMin' => 181], 'lengthInMin'],
            'length not integer' => [['lengthInMin' => 'sok'], 'lengthInMin'],
            'invalid type' => [['type' => 'wifi'], 'type'],
            'gps not boolean' => [['isGPSNeeded' => 'igen'], 'isGPSNeeded'],
            'latitude out of range' => [['isGPSNeeded' => true, 'latitude' => 91, 'longitude' => 0], 'latitude'],
            'longitude out of range' => [['isGPSNeeded' => true, 'latitude' => 0, 'longitude' => 181], 'longitude'],
        ];
    }

    #[DataProvider('invalidCatalogs')]
    public function test_create_validation(array $overrides, string $errorField): void
    {
        $this->postJson($this->url('/create'), $this->catalogData($overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errorField);

        $this->assertDatabaseCount('catalogs', 0);
    }

    public function test_cannot_create_catalog_in_other_users_event(): void
    {
        $this->postJson($this->url('/create', $this->foreignEvent()), $this->catalogData())->assertNotFound();

        $this->assertDatabaseCount('catalogs', 0);
    }

    public function test_create_rejects_non_integer_event_id(): void
    {
        $this->postJson('/api/events/abc/catalogs/create', $this->catalogData())->assertUnprocessable();
    }

    // ---- show ----

    public function test_show_catalog(): void
    {
        $catalog = $this->createCatalog($this->event);

        $this->getJson($this->url("/{$catalog->id}"))
            ->assertOk()
            ->assertJsonPath('id', $catalog->id);
    }

    public function test_show_catalog_through_wrong_event_returns_404(): void
    {
        $catalog = $this->createCatalog($this->createEvent($this->user));

        $this->getJson($this->url("/{$catalog->id}"))->assertNotFound();
    }

    public function test_show_catalog_of_other_users_event_returns_404(): void
    {
        $foreign = $this->foreignEvent();
        $catalog = $this->createCatalog($foreign);

        $this->getJson($this->url("/{$catalog->id}", $foreign))->assertNotFound();
    }

    public function test_show_rejects_non_integer_catalog_id(): void
    {
        $this->getJson($this->url('/abc'))->assertUnprocessable();
    }

    // ---- update ----

    public function test_update_name(): void
    {
        $catalog = $this->createCatalog($this->event);

        $this->postJson($this->url("/{$catalog->id}"), ['name' => 'Új név'])
            ->assertStatus(201)
            ->assertJsonPath('name', 'Új név')
            ->assertJsonPath('qrURL', null);

        $this->assertSame('Új név', $catalog->fresh()->name);
    }

    public function test_update_requires_at_least_one_field(): void
    {
        $catalog = $this->createCatalog($this->event);

        $this->postJson($this->url("/{$catalog->id}"), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_update_rejects_length_over_180(): void
    {
        $catalog = $this->createCatalog($this->event);

        $this->postJson($this->url("/{$catalog->id}"), ['lengthInMin' => 181])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('lengthInMin');
    }

    public function test_finished_catalog_cannot_be_updated(): void
    {
        $catalog = $this->createExpiredCatalog($this->event);

        $this->postJson($this->url("/{$catalog->id}"), ['name' => 'Új név'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('catalog');
    }

    public function test_turning_gps_off_clears_coordinates(): void
    {
        $catalog = $this->createCatalog($this->event, $this->gpsAttributes());

        $this->postJson($this->url("/{$catalog->id}"), ['isGPSNeeded' => false])->assertStatus(201);

        $catalog->refresh();
        $this->assertFalse((bool) $catalog->isGPSNeeded);
        $this->assertNull($catalog->latitude);
        $this->assertNull($catalog->longitude);
    }

    public function test_turning_gps_on_requires_coordinates(): void
    {
        $catalog = $this->createCatalog($this->event);

        $this->postJson($this->url("/{$catalog->id}"), ['isGPSNeeded' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude', 'longitude']);
    }

    public function test_turning_gps_on_stores_coordinates(): void
    {
        $catalog = $this->createCatalog($this->event);

        $this->postJson($this->url("/{$catalog->id}"), [
            'isGPSNeeded' => true, 'latitude' => self::LAT, 'longitude' => self::LNG,
        ])->assertStatus(201);

        $catalog->refresh();
        $this->assertTrue((bool) $catalog->isGPSNeeded);
        $this->assertEqualsWithDelta(self::LAT, (float) $catalog->latitude, 0.0001);
    }

    public function test_cannot_update_catalog_of_other_users_event(): void
    {
        $foreign = $this->foreignEvent();
        $catalog = $this->createCatalog($foreign);

        $this->postJson($this->url("/{$catalog->id}", $foreign), ['name' => 'Feltört'])->assertNotFound();
    }

    // ---- destroy ----

    public function test_delete_catalog(): void
    {
        $catalog = $this->createCatalog($this->event);
        $catalog->users()->attach(User::factory()->create());

        $this->deleteJson($this->url("/{$catalog->id}"))->assertOk();

        $this->assertModelMissing($catalog);
        $this->assertDatabaseCount('catalog_user', 0);
    }

    public function test_delete_qr_catalog_removes_qr_image(): void
    {
        Storage::disk('public')->put('test-qr.svg', '<svg/>');
        $catalog = $this->createCatalog($this->event, [
            'type' => 'qr',
            'signUpCode' => fake()->unique()->regexify('[A-Z0-9]{20}'),
            'qrFileName' => 'test-qr.svg',
        ]);

        $this->deleteJson($this->url("/{$catalog->id}"))->assertOk();

        Storage::disk('public')->assertMissing('test-qr.svg');
    }

    public function test_cannot_delete_catalog_of_other_users_event(): void
    {
        $foreign = $this->foreignEvent();
        $catalog = $this->createCatalog($foreign);

        $this->deleteJson($this->url("/{$catalog->id}", $foreign))->assertNotFound();

        $this->assertModelExists($catalog);
    }

    // ---- extend ----

    public function test_extend_adds_minutes(): void
    {
        $catalog = $this->createCatalog($this->event, ['lengthInMin' => 30]);

        $this->postJson($this->url("/{$catalog->id}/extend"), ['minutes' => 10])
            ->assertOk()
            ->assertJsonPath('lengthInMin', 40);

        $this->assertSame(40, (int) $catalog->fresh()->lengthInMin);
    }

    public function test_extend_is_capped_at_180_minutes(): void
    {
        $catalog = $this->createCatalog($this->event, ['lengthInMin' => 175]);

        $this->postJson($this->url("/{$catalog->id}/extend"), ['minutes' => 10])
            ->assertOk()
            ->assertJsonPath('lengthInMin', 180);
    }

    public function test_finished_catalog_cannot_be_extended(): void
    {
        $catalog = $this->createExpiredCatalog($this->event);

        $this->postJson($this->url("/{$catalog->id}/extend"), ['minutes' => 10])->assertForbidden();
    }

    public function test_extend_validation(): void
    {
        $catalog = $this->createCatalog($this->event);

        $this->postJson($this->url("/{$catalog->id}/extend"), ['minutes' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('minutes');

        $this->postJson($this->url("/{$catalog->id}/extend"), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('minutes');
    }

    public function test_cannot_extend_catalog_of_other_users_event(): void
    {
        $foreign = $this->foreignEvent();
        $catalog = $this->createCatalog($foreign);

        $this->postJson($this->url("/{$catalog->id}/extend", $foreign), ['minutes' => 10])->assertNotFound();
    }

    // ---- add user via email ----

    public function test_add_user_via_email(): void
    {
        $catalog = $this->createCatalog($this->event);
        $student = User::factory()->create(['email' => 'diak@example.com']);

        $this->postJson($this->url("/{$catalog->id}/addUserViaEmail"), ['email' => 'DIAK@example.com'])
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.email', 'diak@example.com')
            ->assertJsonMissingPath('0.password');

        $this->assertDatabaseHas('catalog_user', ['catalog_id' => $catalog->id, 'user_id' => $student->id]);
    }

    public function test_add_unknown_user_via_email_fails(): void
    {
        $catalog = $this->createCatalog($this->event);

        $this->postJson($this->url("/{$catalog->id}/addUserViaEmail"), ['email' => 'nobody@example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_add_already_signed_up_user_via_email_fails(): void
    {
        $catalog = $this->createCatalog($this->event);
        $student = User::factory()->create();
        $catalog->users()->attach($student);

        $this->postJson($this->url("/{$catalog->id}/addUserViaEmail"), ['email' => $student->email])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('catalog_user', 1);
    }

    public function test_add_user_via_email_validation(): void
    {
        $catalog = $this->createCatalog($this->event);

        $this->postJson($this->url("/{$catalog->id}/addUserViaEmail"), ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_cannot_add_user_via_email_to_other_users_catalog(): void
    {
        $foreign = $this->foreignEvent();
        $catalog = $this->createCatalog($foreign);
        $student = User::factory()->create();

        $this->postJson($this->url("/{$catalog->id}/addUserViaEmail", $foreign), ['email' => $student->email])
            ->assertNotFound();

        $this->assertDatabaseCount('catalog_user', 0);
    }

    // ---- add user via identifier ----

    public function test_add_user_via_identifier(): void
    {
        $catalog = $this->createCatalog($this->event);
        $student = User::factory()->create(['identifier' => 'DIAK01']);

        $this->postJson($this->url("/{$catalog->id}/addUserViaIdentifier"), ['identifier' => 'DIAK01'])
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.identifier', 'DIAK01');

        $this->assertDatabaseHas('catalog_user', ['catalog_id' => $catalog->id, 'user_id' => $student->id]);
    }

    public function test_add_unknown_user_via_identifier_fails(): void
    {
        $catalog = $this->createCatalog($this->event);

        $this->postJson($this->url("/{$catalog->id}/addUserViaIdentifier"), ['identifier' => 'NINCS01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('identifier');
    }

    public function test_add_already_signed_up_user_via_identifier_fails(): void
    {
        $catalog = $this->createCatalog($this->event);
        $student = User::factory()->create();
        $catalog->users()->attach($student);

        $this->postJson($this->url("/{$catalog->id}/addUserViaIdentifier"), ['identifier' => $student->identifier])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('identifier');
    }

    public function test_add_user_via_identifier_validation(): void
    {
        $catalog = $this->createCatalog($this->event);

        $this->postJson($this->url("/{$catalog->id}/addUserViaIdentifier"), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('identifier');
    }

    public function test_cannot_add_user_via_identifier_through_wrong_event(): void
    {
        $catalog = $this->createCatalog($this->createEvent($this->user));
        $student = User::factory()->create();

        $this->postJson($this->url("/{$catalog->id}/addUserViaIdentifier"), ['identifier' => $student->identifier])
            ->assertNotFound();
    }
}
