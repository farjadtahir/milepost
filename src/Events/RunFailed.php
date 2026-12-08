<?php

namespace Milepost\Events;

use Milepost\Models\Run;

class RunFailed
{
    public function __construct(public Run $run) {}
}
