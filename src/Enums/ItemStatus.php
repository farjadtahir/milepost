<?php

namespace Milepost\Enums;

enum ItemStatus: string
{
    case Completed = 'completed';
    case Failed = 'failed';
    case Skipped = 'skipped';

    /**
     * The counter column on the runs table that tracks this status.
     */
    public function counterColumn(): string
    {
        return match ($this) {
            self::Completed => 'processed_count',
            self::Failed => 'failed_count',
            self::Skipped => 'skipped_count',
        };
    }
}
