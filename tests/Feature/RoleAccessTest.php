<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_always_assigns_student_role_and_returns_token(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Test Student',
            'email' => 'student@num.edu.kh',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.role', User::ROLE_STUDENT)
            ->assertJsonStructure(['success', 'message', 'data' => ['id', 'name', 'email', 'role'], 'token']);

        $token = $response->json('token');
        $this->assertNotEmpty($token);

        $this->withToken($token)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'student@num.edu.kh')
            ->assertJsonPath('data.role', User::ROLE_STUDENT);
    }

    public function test_login_issues_token_and_logout_revokes_it(): void
    {
        $user = User::factory()->create([
            'email' => 'login@num.edu.kh',
            'password' => 'secret123',
            'role' => User::ROLE_STUDENT,
        ]);

        $login = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'secret123',
        ])->assertOk()
            ->assertJsonPath('data.role', User::ROLE_STUDENT)
            ->assertJsonStructure(['token']);

        $token = $login->json('token');

        $this->withToken($token)->getJson('/api/me')->assertOk();
        $this->withToken($token)->postJson('/api/logout')->assertOk();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_student_is_forbidden_from_admin_routes_and_other_users_data(): void
    {
        $student = User::factory()->create(['role' => User::ROLE_STUDENT]);
        $otherStudent = User::factory()->create(['role' => User::ROLE_STUDENT]);
        $event = Event::factory()->create([
            'date' => now()->addDays(5)->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'seats' => 20,
        ]);
        $otherRegistration = Registration::query()->create([
            'user_id' => $otherStudent->id,
            'event_id' => $event->id,
            'full_name' => $otherStudent->name,
            'email' => $otherStudent->email,
            'phone_number' => '012345678',
            'major' => 'IT',
            'registration_date' => now(),
            'status' => Registration::STATUS_ACTIVE,
        ]);

        $token = ApiToken::issueFor($student);

        // Unauthenticated requests to protected routes return 401.
        $this->getJson('/api/me')->assertUnauthorized();
        $this->getJson('/api/users')->assertUnauthorized();
        $this->getJson('/api/admin/stats')->assertUnauthorized();
        $this->postJson('/api/events', [])->assertUnauthorized();

        // Public event browsing still works without auth.
        $this->getJson('/api/events')->assertOk();
        $this->getJson('/api/events/featured')->assertOk();
        $this->getJson("/api/events/{$event->id}")->assertOk();

        // Student blocked from admin endpoints.
        $this->withToken($token)->getJson('/api/admin/stats')->assertForbidden();
        $this->withToken($token)->getJson('/api/users')->assertForbidden();
        $this->withToken($token)->postJson('/api/users', [
            'name' => 'Another',
            'email' => 'another@num.edu.kh',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertForbidden();
        $this->withToken($token)->deleteJson("/api/users/{$otherStudent->id}")->assertForbidden();
        $this->withToken($token)->postJson('/api/events', [
            'title' => 'Unauthorized Event',
        ])->assertForbidden();
        $this->withToken($token)->deleteJson("/api/events/{$event->id}")->assertForbidden();

        // Student cannot access or update another user's profile or registration.
        $this->withToken($token)->getJson("/api/users/{$otherStudent->id}")->assertForbidden();
        $this->withToken($token)->getJson("/api/registrations/{$otherRegistration->id}")->assertForbidden();
        $this->withToken($token)->getJson("/api/registrations?user_id={$otherStudent->id}")->assertForbidden();
        $this->withToken($token)->patchJson("/api/registrations/{$otherRegistration->id}/cancel", [
            'user_id' => $otherStudent->id,
        ])->assertForbidden();
        $this->withToken($token)->deleteJson("/api/registrations/{$otherRegistration->id}")->assertForbidden();

        // Student cannot self-promote to admin when updating own profile.
        $this->withToken($token)->putJson("/api/users/{$student->id}", [
            'name' => 'Student Renamed',
            'email' => $student->email,
            'role' => User::ROLE_ADMIN,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Student Renamed')
            ->assertJsonPath('data.role', User::ROLE_STUDENT);

        // Student index only returns own registrations.
        $this->withToken($token)
            ->getJson('/api/registrations')
            ->assertOk()
            ->assertJsonCount(0, 'data.registrations');
    }

    public function test_admin_can_access_stats_and_manage_users_events_and_registrations(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->create(['role' => User::ROLE_STUDENT]);
        $token = ApiToken::issueFor($admin);

        // Admin creates a user and promotes/demotes roles.
        $createdUserId = $this->withToken($token)->postJson('/api/users', [
            'name' => 'New Admin',
            'email' => 'newadmin@num.edu.kh',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => User::ROLE_ADMIN,
        ])->assertCreated()
            ->assertJsonPath('data.role', User::ROLE_ADMIN)
            ->json('data.id');

        $this->withToken($token)->putJson("/api/users/{$student->id}", [
            'name' => $student->name,
            'email' => $student->email,
            'role' => User::ROLE_ADMIN,
        ])->assertOk()
            ->assertJsonPath('data.role', User::ROLE_ADMIN);

        $eventId = $this->withToken($token)->postJson('/api/events', [
            'title' => 'Admin Event',
            'category' => 'Workshop',
            'description' => 'Created by admin',
            'date' => now()->addDays(10)->toDateString(),
            'start_time' => '10:00',
            'end_time' => '12:00',
            'location' => 'Hall A',
            'seats' => 50,
        ])->assertCreated()->json('data.id');

        $this->withToken($token)->getJson('/api/admin/stats')
            ->assertOk()
            ->assertJsonPath('data.total_users', 3)
            ->assertJsonPath('data.total_admins', 3)
            ->assertJsonPath('data.total_students', 0)
            ->assertJsonPath('data.total_events', 1)
            ->assertJsonPath('data.upcoming_events', 1);

        $this->withToken($token)->deleteJson("/api/events/{$eventId}")->assertOk();
        $this->withToken($token)->deleteJson("/api/users/{$createdUserId}")->assertOk();
    }
}
