<?php

namespace Milepost\Facades;

use Illuminate\Support\Facades\Facade;
use Milepost\Models\Run;

/**
 * @method static Run start(string $name, ?int $total = null, ?\Illuminate\Database\Eloquent\Model $owner = null, array $metadata = [], ?string $type = null, ?Run $parent = null)
 * @method static mixed track(\Closure $callback, string $name, ?int $total = null, ?\Illuminate\Database\Eloquent\Model $owner = null, array $metadata = [], ?string $type = null, ?Run $parent = null)
 * @method static \Illuminate\Bus\PendingBatch trackBatch(\Illuminate\Bus\PendingBatch $batch, string $name, ?\Illuminate\Database\Eloquent\Model $owner = null, array $metadata = [])
 * @method static Run|null runForBatch(\Illuminate\Bus\Batch|string $batch)
 * @method static void finishBatch(string $runId, \Illuminate\Bus\Batch $batch)
 * @method static Run|null find(string $id)
 * @method static void authorizeUsing(?\Closure $callback)
 * @method static bool authorizes(?\Illuminate\Contracts\Auth\Authenticatable $user, Run|string $run, string $ability = 'view')
 *
 * @see \Milepost\Milepost
 */
class Milepost extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Milepost\Milepost::class;
    }
}
