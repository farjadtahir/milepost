<?php

namespace Milepost\Enums;

enum RunStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Paused = 'paused';
    case Stalled = 'stalled';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    /**
     * Statuses where a run can still make progress.
     *
     * @return array<int, self>
     */
    public static function active(): array
    {
        return [self::Pending, self::Running, self::Paused, self::Stalled];
    }

    /**
     * Statuses where a run has ended for good.
     *
     * @return array<int, self>
     */
    public static function finished(): array
    {
        return [self::Completed, self::Failed, self::Cancelled];
    }

    public function isActive(): bool
    {
        return in_array($this, self::active(), true);
    }

    public function isFinished(): bool
    {
        return in_array($this, self::finished(), true);
    }

    /**
     * @param  array<int, self>  $statuses
     * @return array<int, string>
     */
    public static function values(array $statuses): array
    {
        return array_map(fn (self $status): string => $status->value, $statuses);
    }
}
