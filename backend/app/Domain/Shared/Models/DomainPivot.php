<?php

namespace App\Domain\Shared\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

abstract class DomainPivot extends Pivot
{
    protected $guarded = ['*'];

    public $incrementing = true;
}
