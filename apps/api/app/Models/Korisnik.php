<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Korisnik extends Authenticatable
{
    use HasApiTokens;

    protected $table = 'korisnik';

    protected $hidden = [
        'lozinka_hash',
    ];
    
}
