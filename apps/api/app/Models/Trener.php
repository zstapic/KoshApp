<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Trener extends Model
{
    protected $table = 'trener';
    public $timestamps = false;       // tablica nema created_at/updated_at
    protected $fillable = ['ime', 'prezime', 'broj_licence', 'id_klub'];

    public function klub()
    {
        return $this->belongsTo(Klub::class, 'id_klub');
    }
}
