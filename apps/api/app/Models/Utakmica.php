<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Utakmica extends Model
{
    protected $table = 'utakmica';
    public $timestamps = false;       // tablica nema created_at/updated_at
    protected $fillable = ['broj_utakmice', 'kolo', 'id_izdanje_lige',
    'id_selekcija_domacin','id_selekcija_gost','datum_vrijeme','id_dvorana',
    'id_glavni_sudac','id_sudac_1','id_sudac_2','id_zapisnicar','pomocni_zapisnicar',
    'mjeritelj_vremena','operater_24s','status','pocetak','id_token_pokretanja',
    'zavrsetak','rezultat_domacin','rezultat_gost','prosvjed','prosvjed_napomena'];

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