<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Utakmica;

class MatchController extends Controller
{
    public function getPlayedMatches(Request $request)
    {
       return $this->upit($request)
        ->whereIn('status', ['Zavrsena', 'Predana'])
        ->get();
    }

     public function getUpcomingMatches(Request $request)
    {
        return $this->upit($request)
            ->where('status', 'Zakazana')
            ->get();
    }

    private function upit(Request $request)
    {
        $podaci = $request->validate([
            'search' => 'nullable|string|max:100',
            'sort' => 'nullable|in:asc,desc',
        ]);

        $query = Utakmica::query()
            ->join('dvorana as d', 'd.id', '=', 'utakmica.id_dvorana')
            ->join('selekcija as sd', 'sd.id', '=', 'utakmica.id_selekcija_domacin')
            ->join('klub as kd', 'kd.id', '=', 'sd.id_klub')
            ->join('selekcija as sg', 'sg.id', '=', 'utakmica.id_selekcija_gost')
            ->join('klub as kg', 'kg.id', '=', 'sg.id_klub')
            ->select('utakmica.*')
            ->with([
                'dvorana',
                'selekcijaDomacin.klub',
                'selekcijaGost.klub',
            ])
            ->where('utakmica.id_zapisnicar', $request->user()->id);

        //pretrazivanje prema dvorani, gostu ili domacinu
        if (!empty($podaci['search'])) {
            $trazi = '%' . $podaci['search'] . '%';

            $query->where(function ($q) use ($trazi) {
                $q->where('kd.naziv', 'like', $trazi)
                  ->orWhere('kg.naziv', 'like', $trazi)
                  ->orWhere('d.naziv', 'like', $trazi);
            });
        }

        //sortiranje prema datumu i vremenu
        if (!empty($podaci['sort'])) {
            $query->orderBy('utakmica.datum_vrijeme', $podaci['sort'])
                  ->orderBy('utakmica.datum_vrijeme', $podaci['sort']);
        } else {
            $query->orderBy('utakmica.datum_vrijeme');
        }

        return $query;
    }
}