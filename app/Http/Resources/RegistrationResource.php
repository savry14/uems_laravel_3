<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RegistrationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'event_id' => $this->event_id,
            'full_name' => $this->full_name ?? $this->user?->name ?? '',
            'email' => $this->email ?? $this->user?->email ?? '',
            'phone_number' => $this->phone_number ?? '',
            'major' => $this->major ?? '',
            'registration_date' => $this->registration_date?->toISOString(),
            'status' => $this->status,
            'effective_status' => $this->effectiveStatus(),
            'can_cancel' => $this->canCancel(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'user' => new UserResource($this->whenLoaded('user')),
            'event' => new EventResource($this->whenLoaded('event')),
        ];
    }
}
