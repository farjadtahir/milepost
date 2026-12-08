<?php

use Milepost\Tests\Fixtures\Member;
use Milepost\Tests\TestCase;

// The job and command fixtures share files, so PSR-4 autoloading cannot find them.
require_once __DIR__.'/Fixtures/Jobs.php';
require_once __DIR__.'/Fixtures/Commands.php';

uses(TestCase::class)->in(__DIR__);

/**
 * A user that can own runs and receive notifications.
 */
function member(?string $email = null): Member
{
    return Member::query()->create([
        'name' => 'Owner',
        'email' => $email ?? uniqid('owner').'@example.com',
        'password' => 'secret',
    ]);
}
