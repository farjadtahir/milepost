<?php

namespace Milepost\Events;

use Milepost\Models\Run;

class RunCompleted
{
    public function __construct(public Run $run) {}
}
