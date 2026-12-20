<?php

namespace App\Http\Controllers;

use App\Models\Utakmica;
use App\Services\MatchEventService;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class MatchEventController extends Controller
{
    //POST /matches/{match}/events
    public function store(Request $request, string $match, MatchEventService $service)
    {
        $utakmica = Utakmica::find($match);

        if (! $utakmica) {
            return response()->json(['message' => 'Utakmica nije pronađena.', 'code' => 'not_found'], 404);
        }

        // događaje upisuje samo zapisničar kojemu je utakmica dodijeljena
        $user = $request->user();
        if ($user->uloga !== 'Zapisnicar' || (int) $utakmica->id_zapisnicar !== (int) $user->id) {
            return response()->json(['message' => 'Nemate pristup ovoj utakmici.', 'code' => 'forbidden'], 403);
        }

        $data = $request->validate($service->rules($request->input('type')));

        $token = $user->currentAccessToken();
        $tokenId = $token instanceof PersonalAccessToken ? (int) $token->id : null;

        return $service->record($utakmica, $data, $tokenId);
    }
}