<?php

namespace Milepost\Tests\Fixtures;

use Illuminate\Foundation\Auth\User;
use Illuminate\Notifications\Notifiable;

class Member extends User
{
    use Notifiable;

    protected $table = 'users';

    protected $guarded = [];
}
