<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\IzdanjeLige;

class LeagueSeasonController extends Controller
{
    //GET /leagueSeason
    public function index()
    {
        $liga = IzdanjeLige::all();
        
        return response()->json([
            'data' => $liga->map(function ($liga) {
                return [
                    'id' => $liga->id,
                    'id_league' => $liga->id_liga,
                    'id_season' => $liga->id_sezona
                ];
            }),
            'meta' => ['page' => 1, 'per_page' => 25, 'total' => count($liga), 'last_page' => 1],
        ]);
    }
}
