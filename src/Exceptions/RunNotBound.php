<?php

namespace Milepost\Exceptions;

use LogicException;

class RunNotBound extends LogicException
{
    public static function forJob(object $job): self
    {
        $class = $job::class;

        return new self(
            "No run is bound to [{$class}]. Dispatch the job to a queue (sync included) so the ".
            'TrackRun middleware can bind one, or wrap the work in Milepost::track() when you call handle() directly.'
        );
    }

    public static function forCommand(object $command): self
    {
        $class = $command::class;

        return new self(
            "No run is bound to [{$class}]. The run is created when the command executes, ".
            'so call commandRun() from handle() and run the command through Artisan.'
        );
    }
}
