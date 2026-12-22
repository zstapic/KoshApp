<?php

namespace App\Http\Controllers;

use App\Models\Utakmica;
use App\Services\MatchEventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class MatchEventController extends Controller
{
    //POST /matches/{match}/events
    public function store(Request $request, string $match, MatchEventService $service)
    {
        $utakmica = $this->findForScorer($request, $match);

        if ($utakmica instanceof JsonResponse) {
            return $utakmica;
        }

        $data = $request->validate($service->rules($request->input('type')));

        return $service->record($utakmica, $data, $this->tokenId($request));
    }

    //POST /matches/{match}/events/{event}/undo
    public function undo(Request $request, string $match, string $event, MatchEventService $service)
    {
        $utakmica = $this->findForScorer($request, $match);

        if ($utakmica instanceof JsonResponse) {
            return $utakmica;
        }

        return $service->undo($utakmica, $event, (int) $request->user()->id, $this->tokenId($request));
    }

    // Utakmica ili odgovor s greškom. Događaje upisuje i poništava samo zapisničar kojemu je utakmica dodijeljena.
    private function findForScorer(Request $request, string $match): Utakmica|JsonResponse
    {
        $utakmica = Utakmica::find($match);

        if (! $utakmica) {
            return response()->json(['message' => 'Utakmica nije pronađena.', 'code' => 'not_found'], 404);
        }

        $user = $request->user();
        if ($user->uloga !== 'Zapisnicar' || (int) $utakmica->id_zapisnicar !== (int) $user->id) {
            return response()->json(['message' => 'Nemate pristup ovoj utakmici.', 'code' => 'forbidden'], 403);
        }

        return $utakmica;
    }

    private function tokenId(Request $request): ?int
    {
        $token = $request->user()->currentAccessToken();

        return $token instanceof PersonalAccessToken ? (int) $token->id : null;
    }
}