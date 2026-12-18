<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Utakmica extends Model
{
    protected $table = 'utakmica';
    public $timestamps = false;       // tablica nema created_at/updated_at

    public function dvorana()
    {
        return $this->belongsTo(Dvorana::class, "id_dvorana");
    }

    public function selekcijaDomacin()
    {
        return $this->belongsTo(Selekcija::class, 'id_selekcija_domacin');
    }

    public function selekcijaGost()
    {
        return $this->belongsTo(Selekcija::class, 'id_selekcija_gost');
    }
}