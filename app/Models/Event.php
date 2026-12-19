<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'title',
    'category',
    'description',
    'image',
    'date',
    'start_time',
    'end_time',
    'location',
    'seats',
])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    public const CATEGORIES = [
        'Workshop',
        'Seminar',
        'Sports',
        'Others',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'seats' => 'integer',
        ];
    }

    /**
     * Get all registrations for this event.
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function activeRegistrations(): HasMany
    {
        return $this->hasMany(Registration::class)
            ->where('status', Registration::STATUS_ACTIVE);
    }

    public function scopeWithActiveRegistrationCount(Builder $query): Builder
    {
        return $query->withCount([
            'registrations as registration_count' => function (Builder $q): void {
                $q->where('status', Registration::STATUS_ACTIVE);
            },
        ]);
    }

    public function scopeUpcoming(Builder $query, ?Carbon $now = null): Builder
    {
        $now ??= now(config('app.timezone'));
        $today = $now->toDateString();
        $currentTime = $now->format('H:i:s');

        return $query->where(function (Builder $q) use ($today, $currentTime): void {
            $q->whereDate('date', '>', $today)
                ->orWhere(function (Builder $sameDay) use ($today, $currentTime): void {
                    $sameDay->whereDate('date', '=', $today)
                        ->where('end_time', '>', $currentTime);
                });
        });
    }

    public function scopeCompleted(Builder $query, ?Carbon $now = null): Builder
    {
        $now ??= now(config('app.timezone'));
        $today = $now->toDateString();
        $currentTime = $now->format('H:i:s');

        return $query->where(function (Builder $q) use ($today, $currentTime): void {
            $q->whereDate('date', '<', $today)
                ->orWhere(function (Builder $sameDay) use ($today, $currentTime): void {
                    $sameDay->whereDate('date', '=', $today)
                        ->where('end_time', '<=', $currentTime);
                });
        });
    }

    public function startDateTime(): Carbon
    {
        $date = $this->date instanceof Carbon
            ? $this->date->format('Y-m-d')
            : (string) $this->date;

        return Carbon::parse("{$date} {$this->start_time}", config('app.timezone'));
    }

    public function endDateTime(): Carbon
    {
        $date = $this->date instanceof Carbon
            ? $this->date->format('Y-m-d')
            : (string) $this->date;

        return Carbon::parse("{$date} {$this->end_time}", config('app.timezone'));
    }

    public function hasFinished(?Carbon $now = null): bool
    {
        $now ??= now(config('app.timezone'));

        return $this->endDateTime()->lessThanOrEqualTo($now);
    }

    public function isAvailableForRegistration(?Carbon $now = null): bool
    {
        return ! $this->hasFinished($now);
    }
}
