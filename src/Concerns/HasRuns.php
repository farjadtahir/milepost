<?php

namespace Milepost\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Milepost\Models\Run;

/**
 * Add to any Eloquent model that owns runs.
 *
 * @mixin Model
 */
trait HasRuns
{
    /**
     * @return MorphMany<Run, $this>
     */
    public function runs(): MorphMany
    {
        return $this->morphMany(Run::class, 'owner');
    }

    /**
     * @return MorphOne<Run, $this>
     */
    public function latestRun(): MorphOne
    {
        return $this->morphOne(Run::class, 'owner')->latestOfMany();
    }
}
