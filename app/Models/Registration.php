<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'event_id',
    'full_name',
    'email',
    'phone_number',
    'major',
    'registration_date',
    'status',
])]
class Registration extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_CANCELLED = 'cancelled';

    public const TAB_UPCOMING = 'upcoming';

    public const TAB_COMPLETED = 'completed';

    public const TAB_CANCELLED = 'cancelled';

    protected $table = 'registration';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'registration_date' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function effectiveStatus(?Carbon $now = null): string
    {
        if ($this->isCancelled()) {
            return self::TAB_CANCELLED;
        }

        if ($this->event !== null && $this->event->hasFinished($now)) {
            return self::TAB_COMPLETED;
        }

        return self::TAB_UPCOMING;
    }

    public function canCancel(?Carbon $now = null): bool
    {
        return $this->isActive()
            && $this->event !== null
            && ! $this->event->hasFinished($now);
    }
}
