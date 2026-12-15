<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Utakmica extends Model
{
    protected $table = 'utakmica';
    public $timestamps = false;       // tablica nema created_at/updated_at
}