<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateProfilePictureRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class UserController extends ApiController
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $payload = $request->safe()->only(['name', 'email', 'password']);
        $payload['role'] = User::ROLE_STUDENT;

        $user = User::query()->create($payload);
        $token = ApiToken::issueFor($user);

        return response()->json([
            'success' => true,
            'message' => 'User registered successfully',
            'data' => (new UserResource($user))->resolve(),
            'token' => $token,
        ], 201);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $payload = $request->safe()->only(['name', 'email', 'password']);
        $payload['role'] = $request->validated('role') ?? User::ROLE_STUDENT;

        $user = User::query()->create($payload);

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

        $token = ApiToken::issueFor($user);

        return response()->json([
            'success' => true,
            'message' => 'Login successful',
            'data' => (new UserResource($user))->resolve(),
            'token' => $token,
        ], 200);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->successResponse(
            (new UserResource($user))->resolve(),
            'Current user retrieved successfully'
        );
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var ApiToken|null $apiToken */
        $apiToken = $request->attributes->get('api_token');
        if ($apiToken) {
            $apiToken->delete();
        }

        return $this->successResponse(null, 'Logged out successfully');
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

    public function show(Request $request, int $id): JsonResponse
    {
        if (! $this->canAccessUser($request, $id)) {
            return $this->errorResponse('Forbidden: you can only view your own profile', 403);
        }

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
        if (! $this->canAccessUser($request, $id)) {
            return $this->errorResponse('Forbidden: you can only update your own profile', 403);
        }

        $user = User::query()->find($id);

        if (! $user) {
            return $this->errorResponse('User not found', 404);
        }

        $payload = $request->safe()->only(['name', 'email']);
        $password = $request->validated('password');
        if (is_string($password) && $password !== '') {
            $payload['password'] = $password;
        }

        /** @var User|null $actor */
        $actor = $request->user();
        $requestedRole = $request->validated('role');
        if ($actor && $actor->isAdmin() && is_string($requestedRole) && $requestedRole !== '') {
            $payload['role'] = $requestedRole;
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
        if (! $this->canAccessUser($request, $id)) {
            return $this->errorResponse('Forbidden: you can only update your own profile picture', 403);
        }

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

    public function removeProfilePicture(Request $request, int $id): JsonResponse
    {
        if (! $this->canAccessUser($request, $id)) {
            return $this->errorResponse('Forbidden: you can only remove your own profile picture', 403);
        }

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

    private function canAccessUser(Request $request, int $targetUserId): bool
    {
        $actor = $request->user();

        return $actor instanceof User && ($actor->isAdmin() || (int) $actor->id === $targetUserId);
    }

    private function deleteStoredProfilePicture(?string $path): void
    {
        if ($path && ! str_starts_with($path, 'http://') && ! str_starts_with($path, 'https://')) {
            Storage::disk('public')->delete($path);
        }
    }
}
