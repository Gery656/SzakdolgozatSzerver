<?php

namespace Tests\Feature\Api;

use App\Models\User;

class MandatoryApiTest extends ApiTestCase
{
    // ---- index ----

    public function test_index_lists_assigned_users_with_name_and_email_only(): void
    {
        $event = $this->createEvent($this->actingAsUser());
        $student = User::factory()->create();
        $event->mandatoryToUsers()->attach($student);

        $this->getJson("/api/events/{$event->id}/mandatory")
            ->assertOk()
            ->assertExactJson([['name' => $student->name, 'email' => $student->email]]);
    }

    public function test_index_of_other_users_event_returns_404(): void
    {
        $this->actingAsUser();
        $foreign = $this->createEvent(User::factory()->create());

        $this->getJson("/api/events/{$foreign->id}/mandatory")->assertNotFound();
    }

    public function test_index_rejects_non_integer_id(): void
    {
        $this->actingAsUser();

        $this->getJson('/api/events/abc/mandatory')->assertUnprocessable();
    }

    // ---- store by email ----

    public function test_assign_users_by_email_reports_results(): void
    {
        $event = $this->createEvent($this->actingAsUser());
        $new = User::factory()->create(['email' => 'anna@example.com']);
        $already = User::factory()->create(['email' => 'bela@example.com']);
        $mixedCase = User::factory()->create(['email' => 'csaba@example.com']);
        $event->mandatoryToUsers()->attach($already);

        $this->postJson("/api/events/{$event->id}/mandatory/email", [
            'emails' => ['anna@example.com', 'bela@example.com', 'CSABA@example.com', 'nincs@example.com'],
        ])
            ->assertOk()
            ->assertJson([
                'tried' => 4,
                'success' => 3,
                'failed' => 1,
                'failedEmails' => ['nincs@example.com'],
                'alreadyAssigned' => ['bela@example.com'],
            ])
            ->assertJsonCount(3, 'assignedUsers');

        foreach ([$new, $already, $mixedCase] as $user) {
            $this->assertDatabaseHas('event_user', ['event_id' => $event->id, 'user_id' => $user->id]);
        }
        $this->assertDatabaseCount('event_user', 3);
    }

    public function test_assign_by_email_validation(): void
    {
        $event = $this->createEvent($this->actingAsUser());

        $this->postJson("/api/events/{$event->id}/mandatory/email", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('emails');

        $this->postJson("/api/events/{$event->id}/mandatory/email", ['emails' => ['ok@example.com', 'not-an-email']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('emails.1');
    }

    public function test_cannot_assign_to_other_users_event(): void
    {
        $this->actingAsUser();
        $foreign = $this->createEvent(User::factory()->create());
        $student = User::factory()->create();

        $this->postJson("/api/events/{$foreign->id}/mandatory/email", ['emails' => [$student->email]])
            ->assertNotFound();

        $this->assertDatabaseCount('event_user', 0);
    }

    // ---- store by identifier ----

    public function test_assign_users_by_identifier_reports_results(): void
    {
        $event = $this->createEvent($this->actingAsUser());
        $new = User::factory()->create(['identifier' => 'ANNA01']);
        $already = User::factory()->create(['identifier' => 'BELA01']);
        $event->mandatoryToUsers()->attach($already);

        $this->postJson("/api/events/{$event->id}/mandatory/identifier", [
            'identifiers' => ['ANNA01', 'BELA01', 'NINCS01'],
        ])
            ->assertOk()
            ->assertJson([
                'tried' => 3,
                'success' => 2,
                'failed' => 1,
                'failedIdentifiers' => ['NINCS01'],
                'alreadyAssigned' => ['BELA01'],
            ])
            ->assertJsonCount(2, 'assignedUsers');

        $this->assertDatabaseHas('event_user', ['event_id' => $event->id, 'user_id' => $new->id]);
    }

    public function test_assign_by_identifier_validation(): void
    {
        $event = $this->createEvent($this->actingAsUser());

        $this->postJson("/api/events/{$event->id}/mandatory/identifier", ['identifiers' => 'ANNA01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('identifiers');

        $this->postJson("/api/events/{$event->id}/mandatory/identifier", ['identifiers' => ['ANNA01', '']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('identifiers.1');
    }

    // ---- destroy ----

    public function test_user_can_be_removed_from_event(): void
    {
        $event = $this->createEvent($this->actingAsUser());
        $student = User::factory()->create();
        $remaining = User::factory()->create();
        $event->mandatoryToUsers()->attach([$student->id, $remaining->id]);

        $this->deleteJson("/api/events/{$event->id}/mandatory", ['email' => $student->email])
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $remaining->id);

        $this->assertDatabaseMissing('event_user', ['event_id' => $event->id, 'user_id' => $student->id]);
    }

    public function test_removing_unassigned_user_returns_404(): void
    {
        $event = $this->createEvent($this->actingAsUser());
        $student = User::factory()->create();

        $this->deleteJson("/api/events/{$event->id}/mandatory", ['email' => $student->email])
            ->assertNotFound();
    }

    public function test_remove_validation(): void
    {
        $event = $this->createEvent($this->actingAsUser());

        $this->deleteJson("/api/events/{$event->id}/mandatory", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_cannot_remove_from_other_users_event(): void
    {
        $this->actingAsUser();
        $foreign = $this->createEvent(User::factory()->create());
        $student = User::factory()->create();
        $foreign->mandatoryToUsers()->attach($student);

        $this->deleteJson("/api/events/{$foreign->id}/mandatory", ['email' => $student->email])
            ->assertNotFound();

        $this->assertDatabaseCount('event_user', 1);
    }
}
