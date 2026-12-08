<?php

namespace Milepost\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Milepost\Concerns\HasRuns;

class Invoice extends Model
{
    use HasRuns;

    protected $table = 'invoices';

    protected $guarded = [];
}
