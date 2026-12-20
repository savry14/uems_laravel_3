<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $registrationCount = (int) ($this->registration_count ?? $this->activeRegistrations()->count());
        $seats = (int) $this->seats;
        $availableSeats = max(0, $seats - $registrationCount);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'category' => $this->category,
            'description' => $this->description,
            'image' => $this->resolveImageUrl(),
            'date' => $this->date instanceof Carbon ? $this->date->format('Y-m-d') : (string) $this->date,
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'location' => $this->location,
            'seats' => $seats,
            'registration_count' => $registrationCount,
            'available_seats' => $availableSeats,
            'is_full' => $availableSeats === 0,
            'is_upcoming' => ! $this->hasFinished(),
        ];
    }

    private function resolveImageUrl(): ?string
    {
        if (! $this->image) {
            return null;
        }

        if (str_starts_with($this->image, 'http://') || str_starts_with($this->image, 'https://')) {
            return $this->image;
        }

        // Serve uploaded media through the API so Flutter Web receives the
        // application's CORS headers instead of relying on the public storage
        // symlink being exposed by the hosting server.
        return url('/api/media/'.ltrim($this->image, '/'));
    }
}
