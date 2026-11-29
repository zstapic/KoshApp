<?php

// Model za tablicu "selekcija" – ekipa kluba u jednoj dobnoj kategoriji (npr. "Ribola U15").
// ClubTeamController ga koristi za rad s tablicom, a veze klub() i kategorija() služe
// da uz selekciju možemo dohvatiti i njezin klub i njezinu kategoriju.
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Selekcija extends Model
{
    protected $table = 'selekcija';
    public $timestamps = false;       // tablica nema created_at/updated_at
    protected $fillable = ['naziv', 'id_klub', 'id_kategorija'];

    // selekcija pripada jednom klubu (strani ključ id_klub)
    public function klub()
    {
        return $this->belongsTo(Klub::class, 'id_klub');
    }

    // selekcija pripada jednoj dobnoj kategoriji (strani ključ id_kategorija)
    public function kategorija()
    {
        return $this->belongsTo(Kategorija::class, 'id_kategorija');
    }
}