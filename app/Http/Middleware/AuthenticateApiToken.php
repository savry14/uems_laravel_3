<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $plainToken = $request->bearerToken();

        if (! is_string($plainToken) || trim($plainToken) === '') {
            return response()->json([
                'success' => false,
                'message' => 'Authentication required',
                'errors' => (object) [],
            ], 401);
        }

        $hashed = hash('sha256', trim($plainToken));

        $apiToken = ApiToken::query()
            ->with('user')
            ->where('token', $hashed)
            ->first();

        if (! $apiToken || ! $apiToken->user || $apiToken->isExpired()) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired authentication token',
                'errors' => (object) [],
            ], 401);
        }

        $apiToken->forceFill(['last_used_at' => now()])->saveQuietly();

        $request->setUserResolver(static fn () => $apiToken->user);
        $request->attributes->set('api_token', $apiToken);

        return $next($request);
    }
}
