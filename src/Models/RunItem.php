<?php

namespace Milepost\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Milepost\Enums\ItemStatus;

/**
 * @property int $id
 * @property string $run_id
 * @property string $item_key
 * @property ItemStatus $status
 * @property string|null $error
 * @property array<string, mixed>|null $metadata
 */
class RunItem extends Model
{
    protected $guarded = [];

    public function getTable(): string
    {
        return config('milepost.tables.items', 'milepost_run_items');
    }

    public function getConnectionName(): ?string
    {
        return config('milepost.connection') ?? parent::getConnectionName();
    }

    protected function casts(): array
    {
        return [
            'status' => ItemStatus::class,
            'metadata' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Run, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class, 'run_id');
    }
}
