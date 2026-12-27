<?php

namespace App\Http\Controllers;

use App\Models\Utakmica;
use App\Services\MatchStateService;
use Illuminate\Http\Request;

// KOSH-104 – izvedeno stanje utakmice
class MatchStateController extends Controller
{
    //GET /matches/{match}/state
    public function show(Request $request, string $match, MatchStateService $service)
    {
        $utakmica = Utakmica::find($match);

        if (! $utakmica) {
            return response()->json(['message' => 'Utakmica nije pronađena.', 'code' => 'not_found'], 404);
        }

        // zapisničar smije samo svoje utakmice; admin sve (TODO: provjera saveza kad bude prijava po savezu)
        $user = $request->user();
        if ($user->uloga === 'Zapisnicar' && (int) $utakmica->id_zapisnicar !== (int) $user->id) {
            return response()->json(['message' => 'Nemate pristup ovoj utakmici.', 'code' => 'forbidden'], 403);
        }

        return response()->json(['data' => $service->build($utakmica)]);
    }
}