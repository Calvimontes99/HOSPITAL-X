<?php

namespace App\Domain\Shared\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

abstract class DomainModel extends Model
{
    use HasFactory;

    protected $guarded = ['*'];
}
