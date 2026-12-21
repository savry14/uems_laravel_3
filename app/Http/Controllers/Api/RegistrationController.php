<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\CancelRegistrationRequest;
use App\Http\Requests\RegistrationIndexRequest;
use App\Http\Requests\StoreDirectRegistrationRequest;
use App\Http\Requests\StoreRegistrationRequest;
use App\Http\Requests\UpdateRegistrationRequest;
use App\Http\Resources\RegistrationResource;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RegistrationController extends ApiController
{
    public function index(RegistrationIndexRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 10);
        $now = now(config('app.timezone'));

        $query = Registration::query()
            ->with([
                'user',
                'event' => static fn ($eventQuery) => $eventQuery->withActiveRegistrationCount(),
            ]);

        if (! empty($validated['user_id'])) {
            $requestedUserId = (int) $validated['user_id'];
            /** @var User|null $actor */
            $actor = $request->user();
            if ($actor && ! $actor->isAdmin() && $requestedUserId !== (int) $actor->id) {
                return $this->errorResponse('Forbidden: you can only view your own registrations', 403);
            }
            $query->where('user_id', $requestedUserId);
        } else {
            /** @var User|null $actor */
            $actor = $request->user();
            if ($actor && ! $actor->isAdmin()) {
                $query->where('user_id', (int) $actor->id);
            }
        }

        if (! empty($validated['event_id'])) {
            $query->where('event_id', (int) $validated['event_id']);
        }

        if (! empty($validated['search'])) {
            $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower(trim($validated['search'])));
            $query->where(function (Builder $q) use ($search): void {
                $q->whereRaw('LOWER(COALESCE(full_name, \'\')) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(COALESCE(phone_number, \'\')) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(COALESCE(major, \'\')) LIKE ?', ["%{$search}%"])
                    ->orWhereHas('event', static fn (Builder $eventQuery) => $eventQuery->whereRaw('LOWER(title) LIKE ?', ["%{$search}%"]))
                    ->orWhereHas('user', static fn (Builder $userQuery) => $userQuery->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"]));
            });
        }

        if (! empty($validated['status'])) {
            match ($validated['status']) {
                Registration::TAB_CANCELLED => $query->where('status', Registration::STATUS_CANCELLED),
                Registration::TAB_UPCOMING => $query
                    ->where('status', Registration::STATUS_ACTIVE)
                    ->whereHas('event', static fn (Builder $q) => $q->upcoming($now)),
                Registration::TAB_COMPLETED => $query
                    ->where('status', Registration::STATUS_ACTIVE)
                    ->whereHas('event', static fn (Builder $q) => $q->completed($now)),
                default => null,
            };
        }

        $registrations = $query
            ->orderByDesc('registration_date')
            ->orderByDesc('id')
            ->paginate($perPage);

        return $this->paginatedResponse(
            $registrations,
            'registrations',
            RegistrationResource::collection($registrations),
            'Registrations retrieved successfully'
        );
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $registration = Registration::query()
            ->with([
                'user',
                'event' => static fn ($eventQuery) => $eventQuery->withActiveRegistrationCount(),
            ])
            ->find($id);

        if (! $registration) {
            return $this->errorResponse('Registration not found', 404);
        }

        /** @var User|null $actor */
        $actor = $request->user();
        if ($actor && ! $actor->isAdmin() && (int) $registration->user_id !== (int) $actor->id) {
            return $this->errorResponse('Forbidden: you can only view your own registration', 403);
        }

        return $this->successResponse(
            (new RegistrationResource($registration))->resolve(),
            'Registration retrieved successfully'
        );
    }

    public function store(StoreRegistrationRequest $request, int $id): JsonResponse
    {
        $validated = $request->validated();
        /** @var User|null $actor */
        $actor = $request->user();
        $userId = isset($validated['user_id'])
            ? (int) $validated['user_id']
            : (int) ($actor?->id ?? 0);

        if ($actor && ! $actor->isAdmin() && $userId !== (int) $actor->id) {
            return $this->errorResponse('Forbidden: you can only register for yourself', 403);
        }

        $result = $this->createOrReactivateRegistration(
            userId: $userId,
            eventId: $id,
            attributes: $validated,
            status: Registration::STATUS_ACTIVE,
        );

        if ($result['error']) {
            return $this->errorResponse($result['message'], $result['status']);
        }

        /** @var Registration $registration */
        $registration = $result['registration'];
        $registration->load([
            'user',
            'event' => static fn ($eventQuery) => $eventQuery->withActiveRegistrationCount(),
        ]);

        return $this->successResponse(
            (new RegistrationResource($registration))->resolve(),
            $result['message'],
            $result['status']
        );
    }

    public function storeDirect(StoreDirectRegistrationRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $userId = (int) $validated['user_id'];
        $eventId = (int) $validated['event_id'];
        $status = (string) ($validated['status'] ?? Registration::STATUS_ACTIVE);

        $result = $this->createOrReactivateRegistration(
            userId: $userId,
            eventId: $eventId,
            attributes: $validated,
            status: $status,
        );

        if ($result['error']) {
            return $this->errorResponse($result['message'], $result['status']);
        }

        /** @var Registration $registration */
        $registration = $result['registration'];
        $registration->load([
            'user',
            'event' => static fn ($eventQuery) => $eventQuery->withActiveRegistrationCount(),
        ]);

        return $this->successResponse(
            (new RegistrationResource($registration))->resolve(),
            $result['message'],
            $result['status']
        );
    }

    public function update(UpdateRegistrationRequest $request, int $id): JsonResponse
    {
        $validated = $request->validated();

        $result = DB::transaction(function () use ($validated, $id): array {
            $registration = Registration::query()
                ->whereKey($id)
                ->lockForUpdate()
                ->first();

            if (! $registration) {
                return ['error' => true, 'status' => 404, 'message' => 'Registration not found'];
            }

            $targetUserId = (int) ($validated['user_id'] ?? $registration->user_id);
            $targetEventId = (int) ($validated['event_id'] ?? $registration->event_id);
            $targetStatus = (string) ($validated['status'] ?? $registration->status);

            $event = Event::query()->whereKey($targetEventId)->lockForUpdate()->first();
            if (! $event) {
                return ['error' => true, 'status' => 404, 'message' => 'Event not found'];
            }

            $duplicate = Registration::query()
                ->where('user_id', $targetUserId)
                ->where('event_id', $targetEventId)
                ->where('id', '!=', $registration->id)
                ->lockForUpdate()
                ->first();

            if ($duplicate) {
                return ['error' => true, 'status' => 409, 'message' => 'This user already has a registration for the selected event'];
            }

            $needsSeatCheck = $targetStatus === Registration::STATUS_ACTIVE
                && (! $registration->isActive() || (int) $registration->event_id !== $targetEventId);

            if ($needsSeatCheck) {
                if (! $event->isAvailableForRegistration()) {
                    return ['error' => true, 'status' => 400, 'message' => 'This event has already ended and is no longer open for registration'];
                }

                $activeCount = Registration::query()
                    ->where('event_id', $targetEventId)
                    ->where('status', Registration::STATUS_ACTIVE)
                    ->where('id', '!=', $registration->id)
                    ->count();

                if ($activeCount >= $event->seats) {
                    return ['error' => true, 'status' => 409, 'message' => 'The event is already full'];
                }
            }

            $registration->update([
                'user_id' => $targetUserId,
                'event_id' => $targetEventId,
                'full_name' => $validated['full_name'],
                'email' => $validated['email'],
                'phone_number' => $validated['phone_number'],
                'major' => $validated['major'] ?? null,
                'status' => $targetStatus,
            ]);

            return ['error' => false, 'status' => 200, 'message' => 'Registration updated successfully', 'registration' => $registration];
        });

        if ($result['error']) {
            return $this->errorResponse($result['message'], $result['status']);
        }

        /** @var Registration $registration */
        $registration = $result['registration'];
        $registration->load([
            'user',
            'event' => static fn ($eventQuery) => $eventQuery->withActiveRegistrationCount(),
        ]);

        return $this->successResponse(
            (new RegistrationResource($registration))->resolve(),
            $result['message']
        );
    }

    public function destroy(int $id): JsonResponse
    {
        $registration = Registration::query()->find($id);

        if (! $registration) {
            return $this->errorResponse('Registration not found', 404);
        }

        $registration->delete();

        return $this->successResponse(null, 'Registration deleted successfully');
    }

    public function cancel(CancelRegistrationRequest $request, int $id): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();
        $isAdmin = $actor?->isAdmin() ?? false;
        $requestedUserId = $request->validated('user_id');
        $effectiveUserId = $requestedUserId !== null
            ? (int) $requestedUserId
            : (int) ($actor?->id ?? 0);

        $result = DB::transaction(function () use ($actor, $isAdmin, $effectiveUserId, $id): array {
            $registration = Registration::query()
                ->with('event')
                ->whereKey($id)
                ->lockForUpdate()
                ->first();

            if (! $registration) {
                return ['error' => true, 'status' => 404, 'message' => 'Registration not found'];
            }

            if (! $isAdmin) {
                if ((int) $registration->user_id !== (int) ($actor?->id ?? 0) || (int) $registration->user_id !== $effectiveUserId) {
                    return ['error' => true, 'status' => 403, 'message' => 'The submitted user does not own this registration'];
                }
            }

            if ($registration->isCancelled()) {
                return ['error' => true, 'status' => 400, 'message' => 'This registration is already cancelled'];
            }

            if (! $registration->event || $registration->event->hasFinished()) {
                return ['error' => true, 'status' => 400, 'message' => 'Completed events cannot be cancelled'];
            }

            $registration->update(['status' => Registration::STATUS_CANCELLED]);

            return ['error' => false, 'status' => 200, 'message' => 'Registration cancelled successfully', 'registration' => $registration];
        });

        if ($result['error']) {
            return $this->errorResponse($result['message'], $result['status']);
        }

        /** @var Registration $registration */
        $registration = $result['registration'];
        $registration->load([
            'user',
            'event' => static fn ($eventQuery) => $eventQuery->withActiveRegistrationCount(),
        ]);

        return $this->successResponse(
            (new RegistrationResource($registration))->resolve(),
            $result['message']
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function createOrReactivateRegistration(
        int $userId,
        int $eventId,
        array $attributes,
        string $status,
    ): array {
        return DB::transaction(function () use ($userId, $eventId, $attributes, $status): array {
            $user = User::query()->find($userId);
            if (! $user) {
                return ['error' => true, 'status' => 404, 'message' => 'User not found'];
            }

            $event = Event::query()->whereKey($eventId)->lockForUpdate()->first();
            if (! $event) {
                return ['error' => true, 'status' => 404, 'message' => 'Event not found'];
            }

            if ($status === Registration::STATUS_ACTIVE && ! $event->isAvailableForRegistration()) {
                return ['error' => true, 'status' => 400, 'message' => 'This event has already ended and is no longer open for registration'];
            }

            $existing = Registration::query()
                ->where('user_id', $userId)
                ->where('event_id', $event->id)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->isActive()) {
                return ['error' => true, 'status' => 409, 'message' => 'You are already registered for this event'];
            }

            if ($status === Registration::STATUS_ACTIVE) {
                $activeCount = Registration::query()
                    ->where('event_id', $event->id)
                    ->where('status', Registration::STATUS_ACTIVE)
                    ->count();

                if ($activeCount >= $event->seats) {
                    return ['error' => true, 'status' => 409, 'message' => 'The event is already full'];
                }
            }

            $fullName = $attributes['full_name'] ?? $user->name;
            $email = $attributes['email'] ?? $user->email;
            $phoneNumber = $attributes['phone_number'] ?? null;
            $major = $attributes['major'] ?? null;

            if ($existing && $existing->isCancelled()) {
                $existing->update([
                    'full_name' => $fullName,
                    'email' => $email,
                    'phone_number' => $phoneNumber,
                    'major' => $major,
                    'status' => $status,
                    'registration_date' => now(),
                ]);

                return [
                    'error' => false,
                    'status' => 200,
                    'message' => 'Registration reactivated successfully',
                    'registration' => $existing,
                ];
            }

            $registration = Registration::query()->create([
                'user_id' => $userId,
                'event_id' => $event->id,
                'full_name' => $fullName,
                'email' => $email,
                'phone_number' => $phoneNumber,
                'major' => $major,
                'registration_date' => now(),
                'status' => $status,
            ]);

            return [
                'error' => false,
                'status' => 201,
                'message' => 'Registration successful',
                'registration' => $registration,
            ];
        });
    }
}
