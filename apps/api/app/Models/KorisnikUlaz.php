<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KorisnikUlaz extends Model
{
    protected $table = 'korisnik';
    public $timestamps = false;       // tablica nema created_at/updated_at
    protected $fillable = ['korisnicko_ime', 'uloga', 'id_savez','aktivan','lozinka_hash'];
}
