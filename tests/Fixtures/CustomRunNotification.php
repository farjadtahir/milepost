<?php

namespace Milepost\Tests\Fixtures;

use Milepost\Notifications\RunNotification;

class CustomRunNotification extends RunNotification
{
    protected function subject(): string
    {
        return 'Custom: '.parent::subject();
    }
}
