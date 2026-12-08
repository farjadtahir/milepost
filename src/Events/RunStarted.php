<?php

namespace Milepost\Events;

use Milepost\Models\Run;

class RunStarted
{
    public function __construct(public Run $run) {}
}
