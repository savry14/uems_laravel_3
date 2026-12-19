<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\UpdateProfilePictureRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class UserController extends ApiController
{
    public function register(RegisterRequest $request): JsonResponse
    {
        return $this->store($request);
    }

    public function store(RegisterRequest $request): JsonResponse
    {
        $user = User::query()->create($request->safe()->only(['name', 'email', 'password']));

        return $this->successResponse(
            (new UserResource($user))->resolve(),
            'User created successfully',
            201
        );
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::query()
            ->where('email', $request->validated('email'))
            ->first();

        if (! $user || ! Hash::check((string) $request->validated('password'), $user->password)) {
            return $this->errorResponse('Invalid email or password', 401);
        }

        return $this->successResponse(
            (new UserResource($user))->resolve(),
            'Login successful'
        );
    }

    public function index(Request $request): JsonResponse
    {
        $query = User::query()->orderBy('id');
        $search = trim((string) $request->query('search', ''));

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($search));
            $query->where(function ($q) use ($escaped): void {
                $q->whereRaw('LOWER(name) LIKE ?', ["%{$escaped}%"])
                    ->orWhereRaw('LOWER(email) LIKE ?', ["%{$escaped}%"]);
            });
        }

        return $this->successResponse([
            'users' => UserResource::collection($query->get())->resolve(),
        ], 'Users retrieved successfully');
    }

    public function show(int $id): JsonResponse
    {
        $user = User::query()->find($id);

        if (! $user) {
            return $this->errorResponse('User not found', 404);
        }

        return $this->successResponse(
            (new UserResource($user))->resolve(),
            'User retrieved successfully'
        );
    }

    public function update(UpdateUserRequest $request, int $id): JsonResponse
    {
        $user = User::query()->find($id);

        if (! $user) {
            return $this->errorResponse('User not found', 404);
        }

        $payload = $request->safe()->only(['name', 'email']);
        $password = $request->validated('password');
        if (is_string($password) && $password !== '') {
            $payload['password'] = $password;
        }

        if ($request->hasFile('profile_picture')) {
            $this->deleteStoredProfilePicture($user->profile_picture);
            $payload['profile_picture'] = $request->file('profile_picture')->store('profile_pictures', 'public');
        } elseif ($request->boolean('remove_profile_picture')) {
            $this->deleteStoredProfilePicture($user->profile_picture);
            $payload['profile_picture'] = null;
        }

        $user->fill($payload);
        $user->save();

        return $this->successResponse(
            (new UserResource($user->fresh()))->resolve(),
            'User updated successfully'
        );
    }

    public function updateProfilePicture(UpdateProfilePictureRequest $request, int $id): JsonResponse
    {
        $user = User::query()->find($id);

        if (! $user) {
            return $this->errorResponse('User not found', 404);
        }

        $this->deleteStoredProfilePicture($user->profile_picture);
        $user->profile_picture = $request->file('profile_picture')->store('profile_pictures', 'public');
        $user->save();

        return $this->successResponse(
            (new UserResource($user->fresh()))->resolve(),
            'Profile picture updated successfully'
        );
    }

    public function removeProfilePicture(int $id): JsonResponse
    {
        $user = User::query()->find($id);

        if (! $user) {
            return $this->errorResponse('User not found', 404);
        }

        $this->deleteStoredProfilePicture($user->profile_picture);
        $user->profile_picture = null;
        $user->save();

        return $this->successResponse(
            (new UserResource($user->fresh()))->resolve(),
            'Profile picture removed successfully'
        );
    }

    public function destroy(int $id): JsonResponse
    {
        $user = User::query()->find($id);

        if (! $user) {
            return $this->errorResponse('User not found', 404);
        }

        $this->deleteStoredProfilePicture($user->profile_picture);
        $user->delete();

        return $this->successResponse(null, 'User deleted successfully');
    }

    private function deleteStoredProfilePicture(?string $path): void
    {
        if ($path && ! str_starts_with($path, 'http://') && ! str_starts_with($path, 'https://')) {
            Storage::disk('public')->delete($path);
        }
    }
}
