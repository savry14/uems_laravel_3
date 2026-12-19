<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends ApiController
{
    private const ALLOWED_PREFIXES = [
        'profile_pictures/',
        'events/',
    ];

    public function show(string $path): StreamedResponse|JsonResponse
    {
        $normalized = ltrim(str_replace('\\', '/', $path), '/');

        if ($normalized === '' || str_contains($normalized, '..') || str_contains($normalized, "\0")) {
            return $this->errorResponse('Media not found', 404);
        }

        $isAllowed = false;
        foreach (self::ALLOWED_PREFIXES as $prefix) {
            if (str_starts_with($normalized, $prefix)) {
                $isAllowed = true;
                break;
            }
        }

        if (! $isAllowed || ! Storage::disk('public')->exists($normalized)) {
            return $this->errorResponse('Media not found', 404);
        }

        return Storage::disk('public')->response($normalized);
    }
}
