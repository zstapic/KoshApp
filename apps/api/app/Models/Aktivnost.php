<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Događaj utakmice (koš, faul, timeout...). Id je UUID koji generira tablet.
class Aktivnost extends Model
{
    protected $table = 'aktivnost';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
}