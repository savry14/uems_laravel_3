<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NumEventsApiTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        $admin = User::factory()->admin()->create();

        return ApiToken::issueFor($admin);
    }

    public function test_users_can_be_created_retrieved_and_updated_with_admin_auth(): void
    {
        $adminToken = $this->adminToken();

        $response = $this->postJson('/api/register', [
            'name' => 'Sokha Dara',
            'email' => 'sokha@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $userId = $response->assertCreated()
            ->assertJsonPath('data.email', 'sokha@example.test')
            ->assertJsonPath('data.role', User::ROLE_STUDENT)
            ->assertJsonMissingPath('data.email_verified_at')
            ->json('data.id');

        $this->assertTrue(Hash::check('password123', User::query()->findOrFail($userId)->password));

        $this->postJson('/api/register', [
            'name' => 'Duplicate User',
            'email' => '  SOKHA@EXAMPLE.TEST ',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.email.0', 'The email has already been taken.');

        $this->withToken($adminToken)->getJson('/api/users')->assertOk();
        $this->withToken($adminToken)->getJson("/api/users/{$userId}")->assertOk()->assertJsonPath('data.id', $userId);

        $this->withToken($adminToken)->putJson("/api/users/{$userId}", [
            'name' => 'Sokha Updated',
            'email' => 'sokha.updated@example.test',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertOk()->assertJsonPath('data.name', 'Sokha Updated');

        $this->assertTrue(Hash::check('newpassword123', User::query()->findOrFail($userId)->password));

        // Update without password keeps existing password intact.
        $this->withToken($adminToken)->putJson("/api/users/{$userId}", [
            'name' => 'Sokha Kept Password',
            'email' => 'sokha.updated@example.test',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Sokha Kept Password')
            ->assertJsonMissingPath('data.password');

        $this->assertTrue(Hash::check('newpassword123', User::query()->findOrFail($userId)->password));

        // Create user via /api/users and delete user via DELETE /api/users/{id}.
        $createdId = $this->withToken($adminToken)->postJson('/api/users', [
            'name' => 'Managed User',
            'email' => 'managed@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated()
            ->assertJsonPath('data.role', User::ROLE_STUDENT)
            ->assertJsonMissingPath('data.password')
            ->json('data.id');

        $this->withToken($adminToken)->deleteJson("/api/users/{$createdId}")->assertOk();
        $this->withToken($adminToken)->getJson("/api/users/{$createdId}")->assertNotFound();
    }

    public function test_user_profile_picture_can_be_uploaded_served_replaced_and_removed(): void
    {
        Storage::fake('public');

        $user = User::factory()->create([
            'name' => 'Sokha Chan',
            'email' => 'sokha.avatar@example.test',
        ]);
        $userToken = ApiToken::issueFor($user);
        $adminToken = $this->adminToken();

        // Default profile_picture is null.
        $this->withToken($userToken)->getJson("/api/users/{$user->id}")
            ->assertOk()
            ->assertJsonPath('data.profile_picture', null);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $firstAvatar = UploadedFile::fake()->createWithContent('avatar1.png', $pngBytes);

        // Upload profile picture via multipart/form-data.
        $uploadResponse = $this->withToken($userToken)->post(
            "/api/users/{$user->id}/profile-picture",
            ['profile_picture' => $firstAvatar],
            ['Accept' => 'application/json']
        );

        $uploadResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Profile picture updated successfully');

        $firstStoredPath = $user->fresh()->profile_picture;
        $this->assertNotNull($firstStoredPath);
        Storage::disk('public')->assertExists($firstStoredPath);
        $firstUrl = (string) $uploadResponse->json('data.profile_picture');
        $this->assertStringEndsWith('/api/media/'.$firstStoredPath, $firstUrl);

        // Uploaded image is accessible through the CORS-enabled media endpoint for Flutter Web.
        $mediaPath = parse_url($firstUrl, PHP_URL_PATH);
        $this->get((string) $mediaPath, ['Origin' => 'http://localhost:5173'])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*');

        // Re-fetching user profile still returns the uploaded URL.
        $this->withToken($userToken)->getJson("/api/users/{$user->id}")
            ->assertOk()
            ->assertJsonPath('data.profile_picture', $firstUrl);

        // Updating name/email preserves the existing profile picture.
        $this->withToken($userToken)->putJson("/api/users/{$user->id}", [
            'name' => 'Sokha Updated',
            'email' => 'sokha.avatar@example.test',
        ])->assertOk()
            ->assertJsonPath('data.profile_picture', $firstUrl);

        // Replacing profile picture deletes the old file and stores the new one.
        $secondAvatar = UploadedFile::fake()->createWithContent('avatar2.png', $pngBytes);
        $replaceResponse = $this->withToken($userToken)->post(
            "/api/users/{$user->id}/profile-picture",
            ['profile_picture' => $secondAvatar],
            ['Accept' => 'application/json']
        )->assertOk();

        $secondStoredPath = $user->fresh()->profile_picture;
        $this->assertNotNull($secondStoredPath);
        $this->assertNotSame($firstStoredPath, $secondStoredPath);
        Storage::disk('public')->assertMissing($firstStoredPath);
        Storage::disk('public')->assertExists($secondStoredPath);
        $this->assertStringEndsWith('/api/media/'.$secondStoredPath, (string) $replaceResponse->json('data.profile_picture'));

        // Reject invalid file types and oversized uploads.
        $invalidFile = UploadedFile::fake()->create('document.pdf', 10, 'application/pdf');
        $this->withToken($userToken)->post(
            "/api/users/{$user->id}/profile-picture",
            ['profile_picture' => $invalidFile],
            ['Accept' => 'application/json']
        )->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['profile_picture']]);

        $oversizedFile = UploadedFile::fake()->createWithContent('huge.png', $pngBytes.str_repeat('a', 5200 * 1024));
        $this->withToken($userToken)->post(
            "/api/users/{$user->id}/profile-picture",
            ['profile_picture' => $oversizedFile],
            ['Accept' => 'application/json']
        )->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['profile_picture']]);

        // Path traversal on media endpoint is rejected.
        $this->getJson('/api/media/../.env')->assertNotFound();

        // Removing profile picture deletes the file and resets profile_picture to null.
        $this->withToken($userToken)->deleteJson("/api/users/{$user->id}/profile-picture")
            ->assertOk()
            ->assertJsonPath('data.profile_picture', null);

        Storage::disk('public')->assertMissing($secondStoredPath);
        $this->assertNull($user->fresh()->profile_picture);

        // Upload via POST /api/users/{id} multipart update and verify deleteUser cleans it up.
        $thirdAvatar = UploadedFile::fake()->createWithContent('avatar3.png', $pngBytes);
        $this->withToken($userToken)->post("/api/users/{$user->id}", [
            'name' => 'Sokha Multipart',
            'email' => 'sokha.avatar@example.test',
            'profile_picture' => $thirdAvatar,
        ], ['Accept' => 'application/json'])->assertOk();

        $thirdStoredPath = $user->fresh()->profile_picture;
        $this->assertNotNull($thirdStoredPath);
        Storage::disk('public')->assertExists($thirdStoredPath);

        $this->withToken($adminToken)->deleteJson("/api/users/{$user->id}")->assertOk();
        Storage::disk('public')->assertMissing($thirdStoredPath);
    }

    public function test_users_can_login_with_valid_credentials_and_errors_are_handled(): void
    {
        $registerResponse = $this->postJson('/api/register', [
            'name' => 'Dara Meas',
            'email' => 'dara@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated();

        $userId = $registerResponse->json('data.id');

        $loginResponse = $this->postJson('/api/login', [
            'email' => '  DARA@EXAMPLE.TEST ',
            'password' => 'password123',
        ]);

        $loginResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Login successful')
            ->assertJsonPath('data.id', $userId)
            ->assertJsonPath('data.email', 'dara@example.test')
            ->assertJsonPath('data.role', User::ROLE_STUDENT)
            ->assertJsonStructure(['token'])
            ->assertJsonMissingPath('data.email_verified_at');

        $this->postJson('/api/login', [
            'email' => 'dara@example.test',
            'password' => 'wrong-password',
        ])->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Invalid email or password');

        $this->postJson('/api/login', [
            'email' => 'missing@example.test',
            'password' => 'password123',
        ])->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Invalid email or password');

        $this->postJson('/api/login', [])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['email', 'password']]);
    }

    public function test_event_crud_requires_admin_and_is_validated(): void
    {
        $adminToken = $this->adminToken();

        $eventId = $this->withToken($adminToken)->postJson('/api/events', $this->eventPayload())
            ->assertCreated()
            ->assertJsonPath('data.title', 'API Testing Workshop')
            ->json('data.id');

        $this->withToken($adminToken)->putJson("/api/events/{$eventId}", $this->eventPayload(['title' => 'Updated API Workshop']))
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated API Workshop');

        $this->getJson("/api/events/{$eventId}")->assertOk()->assertJsonPath('data.id', $eventId);
        $this->withToken($adminToken)->deleteJson("/api/events/{$eventId}")->assertOk();
        $this->getJson("/api/events/{$eventId}")->assertNotFound();

        $this->withToken($adminToken)->postJson('/api/events', ['title' => 'Incomplete'])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['category', 'description', 'date', 'start_time', 'end_time', 'location', 'seats']]);
    }

    public function test_event_image_can_be_uploaded_replaced_and_deleted(): void
    {
        Storage::fake('public');
        $adminToken = $this->adminToken();

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $firstImage = UploadedFile::fake()->createWithContent('poster1.png', $pngBytes);

        $createResponse = $this->withToken($adminToken)->post('/api/events', $this->eventPayload(['image' => $firstImage]), ['Accept' => 'application/json']);
        $createResponse->assertCreated();

        $eventId = $createResponse->json('data.id');
        $firstStoredPath = Event::query()->findOrFail($eventId)->image;

        $this->assertNotNull($firstStoredPath);
        Storage::disk('public')->assertExists($firstStoredPath);
        $firstUrl = (string) $createResponse->json('data.image');
        $this->assertStringEndsWith('/api/media/'.$firstStoredPath, $firstUrl);

        $mediaPath = parse_url($firstUrl, PHP_URL_PATH);
        $this->get((string) $mediaPath, ['Origin' => 'http://localhost:5173'])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*');

        $secondImage = UploadedFile::fake()->createWithContent('poster2.png', $pngBytes);
        $updateResponse = $this->withToken($adminToken)->post("/api/events/{$eventId}", $this->eventPayload([
            'title' => 'Updated With New Poster',
            'image' => $secondImage,
        ]), ['Accept' => 'application/json']);
        $updateResponse->assertOk()->assertJsonPath('data.title', 'Updated With New Poster');

        $secondStoredPath = Event::query()->findOrFail($eventId)->image;
        $this->assertNotSame($firstStoredPath, $secondStoredPath);
        Storage::disk('public')->assertMissing($firstStoredPath);
        Storage::disk('public')->assertExists($secondStoredPath);

        $invalidFile = UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf');
        $this->withToken($adminToken)->post('/api/events', $this->eventPayload(['image' => $invalidFile]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['image']]);

        $this->withToken($adminToken)->deleteJson("/api/events/{$eventId}")->assertOk();
        Storage::disk('public')->assertMissing($secondStoredPath);
    }

    public function test_events_can_be_listed_searched_filtered_and_viewed_with_seats(): void
    {
        $event = Event::factory()->create(['title' => 'Laravel API Workshop', 'category' => 'Workshop', 'seats' => 3]);
        Registration::factory()->count(2)->for($event)->create();
        Event::factory()->create(['title' => 'Campus Seminar', 'category' => 'Seminar']);

        $this->getJson('/api/events?search=laravel&category=Workshop')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.events.0.registration_count', 2)
            ->assertJsonPath('data.events.0.available_seats', 1);

        $this->getJson('/api/events/featured')->assertOk()->assertJsonPath('data.events.0.id', $event->id);
        $this->getJson('/api/events?category=Invalid')->assertUnprocessable();
    }

    public function test_registration_prevents_duplicates_enforces_seats_and_allows_reregistration(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $userToken = ApiToken::issueFor($user);
        $otherToken = ApiToken::issueFor($otherUser);
        $event = Event::factory()->create(['seats' => 1]);

        $this->withToken($userToken)->postJson("/api/events/{$event->id}/register", ['user_id' => $user->id])
            ->assertCreated()->assertJsonPath('data.status', Registration::STATUS_ACTIVE);
        $this->withToken($userToken)->postJson("/api/events/{$event->id}/register", ['user_id' => $user->id])
            ->assertConflict()->assertJsonPath('message', 'You are already registered for this event');

        $registration = Registration::query()->firstOrFail();
        $this->withToken($otherToken)->patchJson("/api/registrations/{$registration->id}/cancel", ['user_id' => $otherUser->id])
            ->assertForbidden()->assertJsonPath('message', 'The submitted user does not own this registration');
        $this->withToken($userToken)->patchJson("/api/registrations/{$registration->id}/cancel", ['user_id' => $user->id])
            ->assertOk()->assertJsonPath('data.status', Registration::STATUS_CANCELLED);
        $this->withToken($userToken)->postJson("/api/events/{$event->id}/register", ['user_id' => $user->id])
            ->assertOk()->assertJsonPath('message', 'Registration reactivated successfully');
        $this->withToken($otherToken)->postJson("/api/events/{$event->id}/register", ['user_id' => $otherUser->id])
            ->assertConflict()->assertJsonPath('message', 'The event is already full');
    }

    public function test_registrations_are_filtered_by_submitted_user_id_and_status(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $adminToken = $this->adminToken();
        $registration = Registration::factory()->for($owner)->for(Event::factory())->create();

        $this->withToken($adminToken)->getJson("/api/registrations?user_id={$owner->id}&status=upcoming")
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.registrations.0.id', $registration->id);
        $this->withToken($adminToken)->getJson("/api/registrations?user_id={$otherUser->id}")
            ->assertOk()->assertJsonPath('data.pagination.total', 0);
    }

    public function test_completed_events_and_invalid_registration_requests_are_rejected(): void
    {
        $user = User::factory()->create();
        $userToken = ApiToken::issueFor($user);
        $event = Event::factory()->completed()->create();
        $registration = Registration::factory()->for($user)->for($event)->create();

        $this->withToken($userToken)->postJson("/api/events/{$event->id}/register", ['user_id' => $user->id])
            ->assertBadRequest()->assertJsonPath('message', 'This event has already ended and is no longer open for registration');
        $this->withToken($userToken)->patchJson("/api/registrations/{$registration->id}/cancel", ['user_id' => $user->id])
            ->assertBadRequest()->assertJsonPath('message', 'Completed events cannot be cancelled');
        $this->withToken($userToken)->postJson('/api/events/999999/register', [])->assertNotFound();
    }

    public function test_registrations_support_full_crud_and_participant_fields(): void
    {
        $adminToken = $this->adminToken();
        $user = User::factory()->create(['name' => 'Rithy Sok', 'email' => 'rithy@example.test']);
        $otherUser = User::factory()->create();
        $event = Event::factory()->create(['seats' => 5]);
        $secondEvent = Event::factory()->create(['seats' => 5]);

        // Create registration with required participant fields and optional major omitted.
        $createdResponse = $this->withToken($adminToken)->postJson('/api/registrations', [
            'user_id' => $user->id,
            'event_id' => $event->id,
            'full_name' => 'Rithy Sok',
            'email' => 'RITHY@EXAMPLE.TEST',
            'phone_number' => '012 345 678',
        ])->assertCreated()
            ->assertJsonPath('data.full_name', 'Rithy Sok')
            ->assertJsonPath('data.email', 'rithy@example.test')
            ->assertJsonPath('data.phone_number', '012 345 678')
            ->assertJsonPath('data.major', '')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonMissingPath('data.user.password');

        $registrationId = (int) $createdResponse->json('data.id');

        // Duplicate active registration for same user + event is rejected with 409.
        $this->withToken($adminToken)->postJson('/api/registrations', [
            'user_id' => $user->id,
            'event_id' => $event->id,
            'full_name' => 'Rithy Sok',
            'email' => 'rithy@example.test',
            'phone_number' => '012 345 678',
        ])->assertConflict();

        // List all registrations without passing user_id.
        $this->withToken($adminToken)->postJson('/api/registrations', [
            'user_id' => $otherUser->id,
            'event_id' => $event->id,
            'full_name' => 'Dara Chan',
            'email' => 'dara@example.test',
            'phone_number' => '098 765 432',
            'major' => 'Computer Science',
        ])->assertCreated();

        $this->withToken($adminToken)->getJson('/api/registrations')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2);

        // View individual registration details.
        $this->withToken($adminToken)->getJson("/api/registrations/{$registrationId}")
            ->assertOk()
            ->assertJsonPath('data.id', $registrationId)
            ->assertJsonPath('data.event.id', $event->id);

        // Update registration details and move to another event.
        $this->withToken($adminToken)->putJson("/api/registrations/{$registrationId}", [
            'user_id' => $user->id,
            'event_id' => $secondEvent->id,
            'full_name' => 'Rithy Sok Updated',
            'email' => 'rithy.updated@example.test',
            'phone_number' => '+855 12 999 888',
            'major' => 'Information Technology',
            'status' => Registration::STATUS_ACTIVE,
        ])->assertOk()
            ->assertJsonPath('data.full_name', 'Rithy Sok Updated')
            ->assertJsonPath('data.major', 'Information Technology')
            ->assertJsonPath('data.event_id', $secondEvent->id);

        // Validation error on missing required fields.
        $this->withToken($adminToken)->postJson('/api/registrations', [])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['user_id', 'event_id', 'full_name', 'email', 'phone_number']]);

        // Delete registration.
        $this->withToken($adminToken)->deleteJson("/api/registrations/{$registrationId}")->assertOk();
        $this->withToken($adminToken)->getJson("/api/registrations/{$registrationId}")->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function eventPayload(array $overrides = []): array
    {
        return array_replace([
            'title' => 'API Testing Workshop',
            'category' => 'Workshop',
            'description' => 'An event created through the API test.',
            'date' => now()->addDays(10)->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'location' => 'NUM Building A, Room 101',
            'seats' => 30,
        ], $overrides);
    }
}
