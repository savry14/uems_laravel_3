<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class MediaController extends ApiController
{
    private const ALLOWED_PREFIXES = [
        'profile_pictures/',
        'events/',
    ];

    public function show(Request $request, string $path): Response|JsonResponse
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

        $disk = Storage::disk('public');

        if (! $isAllowed || ! $disk->exists($normalized)) {
            return $this->errorResponse('Media not found', 404);
        }

        $fullPath = $disk->path($normalized);
        $contents = @file_get_contents($fullPath);
        if ($contents === false) {
            return $this->errorResponse('Media not found', 404);
        }

        $totalSize = strlen($contents);
        $mimeType = $disk->mimeType($normalized) ?: 'application/octet-stream';
        $baseHeaders = [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="'.basename($normalized).'"',
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'public, max-age=86400',
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Expose-Headers' => 'Content-Length, Content-Range, Accept-Ranges',
        ];

        $rangeHeader = $request->header('Range');
        if (is_string($rangeHeader) && preg_match('/^bytes=(\d*)-(\d*)$/', trim($rangeHeader), $matches) === 1) {
            $start = $matches[1] === '' ? 0 : (int) $matches[1];
            $end = $matches[2] === '' ? ($totalSize - 1) : min((int) $matches[2], $totalSize - 1);

            if ($start >= $totalSize || $start > $end) {
                return response('', 416, array_merge($baseHeaders, [
                    'Content-Range' => "bytes */{$totalSize}",
                ]));
            }

            $length = $end - $start + 1;
            $slice = substr($contents, $start, $length);

            return response($slice, 206, array_merge($baseHeaders, [
                'Content-Length' => (string) $length,
                'Content-Range' => "bytes {$start}-{$end}/{$totalSize}",
            ]));
        }

        return response($contents, 200, array_merge($baseHeaders, [
            'Content-Length' => (string) $totalSize,
        ]));
    }
}
