<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IzdanjeLige extends Model
{
    protected $table = 'izdanje_lige';
    public $timestamps = false;       // tablica nema created_at/updated_at
    protected $fillable = ['ime', 'id_liga', 'id_sezona'];
    //
}
