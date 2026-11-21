<?php

namespace Tests\Feature\Api;

use App\Models\Catalog;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Shared setup for the API feature tests.
 */
abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    /** Distance (in meters) accepted by the GPS check during the tests. */
    protected const MAX_DISTANCE = '100';

    /** Reference location used by GPS catalogs (Budapest). */
    protected const LAT = 47.4979;
    protected const LNG = 19.0402;

    private array $originalEnv = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Notification::fake();

        $this->setEnv('MAX_ACCEPTED_DISTANCE_IN_METERS', self::MAX_DISTANCE);
    }

    protected function tearDown(): void
    {
        foreach ($this->originalEnv as $key => [$server, $env]) {
            if ($server === null) unset($_SERVER[$key]); else $_SERVER[$key] = $server;
            if ($env === null) unset($_ENV[$key]); else $_ENV[$key] = $env;
        }

        parent::tearDown();
    }

    /**
     * The controllers read some values with env() directly, so set them for the test run only.
     */
    protected function setEnv(string $key, string $value): void
    {
        $this->originalEnv[$key] ??= [$_SERVER[$key] ?? null, $_ENV[$key] ?? null];
        $_SERVER[$key] = $value;
        $_ENV[$key] = $value;
    }

    protected function actingAsUser(?User $user = null): User
    {
        $user ??= User::factory()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    protected function createEvent(User $owner, array $attributes = []): Event
    {
        return Event::factory()->for($owner)->create($attributes);
    }

    /**
     * Creates an active, 30 minute long "code" catalog without GPS check unless overridden.
     */
    protected function createCatalog(Event $event, array $attributes = []): Catalog
    {
        return Catalog::factory()->for($event)->create([
            'lengthInMin' => 30,
            'type' => 'code',
            'signUpCode' => fake()->unique()->regexify('[A-Z0-9]{6}'),
            'isGPSNeeded' => false,
            'latitude' => null,
            'longitude' => null,
            'qrFileName' => null,
            'bluetooth_device_id' => null,
            ...$attributes,
        ]);
    }

    protected function createExpiredCatalog(Event $event, array $attributes = []): Catalog
    {
        return $this->createCatalog($event, ['created_at' => now()->subMinutes(31), ...$attributes]);
    }

    protected function gpsAttributes(): array
    {
        return ['isGPSNeeded' => true, 'latitude' => self::LAT, 'longitude' => self::LNG];
    }
}
