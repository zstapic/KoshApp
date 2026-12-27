<?php

namespace App\Http\Controllers;

use App\Models\Utakmica;
use App\Services\MatchFinishService;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

// KOSH-128 – završetak utakmice
class MatchFinishController extends Controller
{
    //POST /matches/{match}/finish
    public function store(Request $request, string $match, MatchFinishService $service)
    {
        $utakmica = Utakmica::find($match);

        if (! $utakmica) {
            return response()->json(['message' => 'Utakmica nije pronađena.', 'code' => 'not_found'], 404);
        }

        // utakmicu završava samo zapisničar kojemu je dodijeljena
        $user = $request->user();
        if ($user->uloga !== 'Zapisnicar' || (int) $utakmica->id_zapisnicar !== (int) $user->id) {
            return response()->json(['message' => 'Nemate pristup ovoj utakmici.', 'code' => 'forbidden'], 403);
        }

        $data = $request->validate($service->rules());

        $token = $user->currentAccessToken();
        $tokenId = $token instanceof PersonalAccessToken ? (int) $token->id : null;

        return $service->finish($utakmica, $data['ended_at'] ?? null, $tokenId);
    }
}
