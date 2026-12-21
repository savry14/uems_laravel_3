<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable([
    'user_id',
    'name',
    'token',
    'last_used_at',
    'expires_at',
])]
class ApiToken extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Issue a new API token for the given user and return the plain-text token.
     */
    public static function issueFor(User $user, string $name = 'flutter-app'): string
    {
        $plainText = Str::random(64);

        static::query()->create([
            'user_id' => $user->id,
            'name' => $name,
            'token' => hash('sha256', $plainText),
        ]);

        return $plainText;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
