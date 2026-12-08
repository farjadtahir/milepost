<?php

namespace Milepost\Events;

use Milepost\Models\Run;

class RunStalled
{
    public function __construct(public Run $run) {}
}
