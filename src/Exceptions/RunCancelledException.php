<?php

namespace Milepost\Exceptions;

use Milepost\Models\Run;
use RuntimeException;

class RunCancelledException extends RuntimeException
{
    public function __construct(public readonly Run $run)
    {
        parent::__construct("Run [{$run->getKey()}] was cancelled.");
    }
}
