<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Dvorana extends Model
{
    protected $table = 'dvorana';
    public $timestamps = false;       // tablica nema created_at/updated_at
    protected $fillable = ['naziv', 'mjesto', 'id_savez'];
}
