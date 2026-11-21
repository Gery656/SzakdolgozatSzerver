<?php

namespace Tests\Feature\Api;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

class EventApiTest extends ApiTestCase
{
    // ---- index ----

    public function test_index_lists_only_own_events(): void
    {
        $user = $this->actingAsUser();
        $own = $this->createEvent($user);
        $this->createEvent(User::factory()->create());

        $this->getJson('/api/events')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $own->id);
    }

    // ---- store ----

    public function test_user_can_create_event(): void
    {
        $user = $this->actingAsUser();

        $this->postJson('/api/events/create', ['name' => 'Matematika', 'description' => 'Heti előadás'])
            ->assertCreated()
            ->assertJsonPath('name', 'Matematika')
            ->assertJsonPath('user_id', $user->id);

        $this->assertDatabaseHas('events', ['name' => 'Matematika', 'user_id' => $user->id]);
    }

    public static function invalidEvents(): array
    {
        return [
            'missing name' => [['description' => 'Leírás'], 'name'],
            'missing description' => [['name' => 'Név'], 'description'],
            'description too long' => [['name' => 'Név', 'description' => str_repeat('a', 201)], 'description'],
            'name not a string' => [['name' => ['x'], 'description' => 'Leírás'], 'name'],
        ];
    }

    #[DataProvider('invalidEvents')]
    public function test_create_validation(array $data, string $errorField): void
    {
        $this->actingAsUser();

        $this->postJson('/api/events/create', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errorField);

        $this->assertDatabaseCount('events', 0);
    }

    // ---- show ----

    public function test_user_can_view_own_event(): void
    {
        $event = $this->createEvent($this->actingAsUser());

        $this->getJson("/api/events/{$event->id}")
            ->assertOk()
            ->assertJsonPath('id', $event->id)
            ->assertJsonPath('name', $event->name);
    }

    public function test_cannot_view_other_users_event(): void
    {
        $this->actingAsUser();
        $foreign = $this->createEvent(User::factory()->create());

        $this->getJson("/api/events/{$foreign->id}")->assertNotFound();
    }

    public function test_show_missing_event_returns_404(): void
    {
        $this->actingAsUser();

        $this->getJson('/api/events/999')->assertNotFound();
    }

    public function test_show_rejects_non_integer_id(): void
    {
        $this->actingAsUser();

        $this->getJson('/api/events/abc')->assertUnprocessable()->assertJsonValidationErrors('id');
    }

    // ---- update ----

    public function test_user_can_update_event_name_only(): void
    {
        $event = $this->createEvent($this->actingAsUser());

        $this->postJson("/api/events/{$event->id}", ['name' => 'Új név'])
            ->assertStatus(201)
            ->assertJsonPath('name', 'Új név')
            ->assertJsonPath('description', $event->description);

        $this->assertDatabaseHas('events', ['id' => $event->id, 'name' => 'Új név', 'description' => $event->description]);
    }

    public function test_user_can_update_event_description_only(): void
    {
        $event = $this->createEvent($this->actingAsUser());

        $this->postJson("/api/events/{$event->id}", ['description' => 'Új leírás'])
            ->assertStatus(201)
            ->assertJsonPath('name', $event->name)
            ->assertJsonPath('description', 'Új leírás');
    }

    public function test_update_requires_at_least_one_field(): void
    {
        $event = $this->createEvent($this->actingAsUser());

        $this->postJson("/api/events/{$event->id}", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'description']);
    }

    public function test_update_rejects_too_long_description(): void
    {
        $event = $this->createEvent($this->actingAsUser());

        $this->postJson("/api/events/{$event->id}", ['description' => str_repeat('a', 201)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('description');
    }

    public function test_cannot_update_other_users_event(): void
    {
        $this->actingAsUser();
        $foreign = $this->createEvent(User::factory()->create());

        $this->postJson("/api/events/{$foreign->id}", ['name' => 'Feltört'])->assertNotFound();

        $this->assertDatabaseMissing('events', ['name' => 'Feltört']);
    }

    // ---- destroy ----

    public function test_user_can_delete_event_with_its_catalogs(): void
    {
        $event = $this->createEvent($this->actingAsUser());
        $catalog = $this->createCatalog($event);

        $this->deleteJson("/api/events/{$event->id}")->assertOk();

        $this->assertModelMissing($event);
        $this->assertModelMissing($catalog);
    }

    public function test_cannot_delete_other_users_event(): void
    {
        $this->actingAsUser();
        $foreign = $this->createEvent(User::factory()->create());

        $this->deleteJson("/api/events/{$foreign->id}")->assertNotFound();

        $this->assertModelExists($foreign);
    }

    public function test_destroy_rejects_non_integer_id(): void
    {
        $this->actingAsUser();

        $this->deleteJson('/api/events/abc')->assertUnprocessable();
    }
}
