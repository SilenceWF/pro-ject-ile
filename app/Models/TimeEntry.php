<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class TimeEntry extends Model
{
    public const SOURCES = ['timer', 'manual', 'sheet'];

    protected $guarded = ['id'];

    protected $casts = ['work_date' => 'date', 'started_at' => 'datetime', 'minutes' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function isRunning(): bool
    {
        return $this->started_at !== null && $this->minutes === null;
    }

    /** Finished entries only (a running timer has no minutes yet). */
    public function scopeDone(Builder $q): Builder
    {
        return $q->whereNotNull('minutes');
    }

    /** Entries from $from to $to inclusive (Y-m-d strings or dates; works on every database). */
    public function scopeBetweenDates(Builder $q, mixed $from, mixed $to): Builder
    {
        return $q->whereDate('work_date', '>=', Carbon::parse($from)->toDateString())->whereDate('work_date', '<=', Carbon::parse($to)->toDateString());
    }

    /** Days before this one can no longer be changed by the person themselves. */
    public static function lockedBefore(): ?Carbon
    {
        $days = (int) setting('time.lock_days', 14);

        return $days > 0 ? today_local()->subDays($days) : null;
    }

    public static function isLockedDate(mixed $date): bool
    {
        $before = self::lockedBefore();

        return $before !== null && Carbon::parse($date)->toDateString() < $before->toDateString();
    }

    public function isLocked(): bool
    {
        return self::isLockedDate($this->work_date);
    }
}
