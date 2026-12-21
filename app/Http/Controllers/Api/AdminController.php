<?php

namespace App\Http\Controllers\Api;

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class AdminController extends ApiController
{
    public function stats(): JsonResponse
    {
        $now = now(config('app.timezone'));

        return $this->successResponse([
            'total_users' => User::query()->count(),
            'total_students' => User::query()->where('role', User::ROLE_STUDENT)->count(),
            'total_admins' => User::query()->where('role', User::ROLE_ADMIN)->count(),
            'total_events' => Event::query()->count(),
            'upcoming_events' => Event::query()->upcoming($now)->count(),
            'total_registrations' => Registration::query()->count(),
            'active_registrations' => Registration::query()
                ->where('status', Registration::STATUS_ACTIVE)
                ->count(),
        ], 'Admin statistics retrieved successfully');
    }
}
