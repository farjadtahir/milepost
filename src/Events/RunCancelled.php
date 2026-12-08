<?php

namespace Milepost\Events;

use Milepost\Models\Run;

class RunCancelled
{
    public function __construct(public Run $run) {}
}
