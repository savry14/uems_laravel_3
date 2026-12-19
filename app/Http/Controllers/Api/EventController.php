<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\EventIndexRequest;
use App\Http\Requests\StoreEventRequest;
use App\Http\Requests\UpdateEventRequest;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Models\Registration;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class EventController extends ApiController
{
    private const FEATURED_LIMIT = 5;

    public function index(EventIndexRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 10);

        $query = Event::query()->withActiveRegistrationCount();

        if (! empty($validated['search'])) {
            $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower(trim($validated['search'])));
            $query->where(function ($q) use ($search): void {
                $q->whereRaw('LOWER(title) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(location) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(description) LIKE ?', ["%{$search}%"]);
            });
        }

        if (! empty($validated['category'])) {
            $query->where('category', $validated['category']);
        }

        if (! empty($validated['status'])) {
            if ($validated['status'] === 'upcoming') {
                $query->upcoming();
            } elseif ($validated['status'] === 'completed') {
                $query->completed();
            }
        }

        $events = $query
            ->orderBy('date')
            ->orderBy('start_time')
            ->paginate($perPage);

        return $this->paginatedResponse(
            $events,
            'events',
            EventResource::collection($events),
            'Events retrieved successfully'
        );
    }

    public function featured(): JsonResponse
    {
        $events = Event::query()
            ->withActiveRegistrationCount()
            ->upcoming()
            ->orderByDesc('registration_count')
            ->orderBy('date')
            ->orderBy('start_time')
            ->limit(self::FEATURED_LIMIT)
            ->get();

        return $this->successResponse([
            'events' => EventResource::collection($events)->resolve(),
            'selection_rule' => 'Upcoming events ordered by highest active registration count, then soonest date and start time (max 5).',
        ], 'Featured events retrieved successfully');
    }

    public function show(int $id): JsonResponse
    {
        $event = Event::query()
            ->withActiveRegistrationCount()
            ->find($id);

        if (! $event) {
            return $this->errorResponse('Event not found', 404);
        }

        return $this->successResponse(
            (new EventResource($event))->resolve(),
            'Event retrieved successfully'
        );
    }

    public function store(StoreEventRequest $request): JsonResponse
    {
        $data = $request->safe()->except(['image']);

        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('events', 'public');
        }

        $event = Event::query()->create($data);
        $event->loadCount([
            'registrations as registration_count' => static fn ($query) => $query->where('status', Registration::STATUS_ACTIVE),
        ]);

        return $this->successResponse(
            (new EventResource($event))->resolve(),
            'Event created successfully',
            201
        );
    }

    public function update(UpdateEventRequest $request, int $id): JsonResponse
    {
        $event = Event::query()->find($id);

        if (! $event) {
            return $this->errorResponse('Event not found', 404);
        }

        $data = $request->safe()->except(['image']);

        if ($request->hasFile('image')) {
            $this->deleteStoredImage($event->image);
            $data['image'] = $request->file('image')->store('events', 'public');
        }

        $event->update($data);
        $event->loadCount([
            'registrations as registration_count' => static fn ($query) => $query->where('status', Registration::STATUS_ACTIVE),
        ]);

        return $this->successResponse(
            (new EventResource($event))->resolve(),
            'Event updated successfully'
        );
    }

    public function destroy(int $id): JsonResponse
    {
        $event = Event::query()->find($id);

        if (! $event) {
            return $this->errorResponse('Event not found', 404);
        }

        $this->deleteStoredImage($event->image);
        $event->delete();

        return $this->successResponse(null, 'Event deleted successfully');
    }

    private function deleteStoredImage(?string $path): void
    {
        if ($path && ! str_starts_with($path, 'http://') && ! str_starts_with($path, 'https://')) {
            Storage::disk('public')->delete($path);
        }
    }
}
