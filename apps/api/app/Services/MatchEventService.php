<?php

namespace App\Services;

use App\Models\Aktivnost;
use App\Models\Utakmica;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Novi tip događaja: dodati redak u TYPES i, ako treba, posebnu provjeru u checkRules().
class MatchEventService
{
    // tip u API-ju => tip u bazi
    private const TYPES = [
        'score_1' => 'Kos_1',
        'score_2' => 'Kos_2',
        'score_3' => 'Kos_3',
    ];

    public function __construct(private MatchStateService $stateService)
    {
    }

    // Pravila validacije zahtjeva
    public function rules(): array
    {
        return [
            'id'            => ['required', 'uuid'],
            'type'          => ['required', Rule::in(array_keys(self::TYPES))],
            'team'          => ['required', Rule::in(['home', 'away'])],
            'player_id'     => ['required', 'integer'],
            'quarter'       => ['required', 'integer', 'min:1'],
            // za koš nisu dopuštena
            'player_out_id' => ['prohibited'],
            'coach_id'      => ['prohibited'],
            'minute'        => ['prohibited'],
        ];
    }

    public function record(Utakmica $utakmica, array $data, ?int $tokenId): JsonResponse
    {
        return DB::transaction(function () use ($utakmica, $data, $tokenId) {
            // zaključavanje retka utakmice da se redni brojevi događaja ne preklope
            $m = Utakmica::lockForUpdate()->find($utakmica->id);
            $teamId = (int) ($data['team'] === 'home' ? $m->id_selekcija_domacin : $m->id_selekcija_gost);

            // idempotentnost: isti id s istim sadržajem vraća postojeći događaj
            $existing = Aktivnost::find($data['id']);
            if ($existing) {
                if ($this->isSame($existing, $m, $data, $teamId)) {
                    return $this->respond($existing, $m, 200);
                }

                return $this->error('Događaj s ovim ID-jem već postoji s drugačijim podacima.', 'event_id_conflict', 409);
            }

            if ($error = $this->checkRules($m, $data, $tokenId)) {
                return $error;
            }

            $event = new Aktivnost();
            $event->forceFill([
                'id'           => $data['id'],
                'redni_broj'   => (int) Aktivnost::where('id_utakmica', $m->id)->max('redni_broj') + 1,
                'id_utakmica'  => $m->id,
                'tip'          => self::TYPES[$data['type']],
                'id_igrac'     => $data['player_id'],
                'id_selekcija' => $teamId,
                'cetvrtina'    => $data['quarter'],
                'minuta'       => null,
                'kreirano'     => now(),
                'ponisten'     => false,
            ])->save();

            return $this->respond($event, $m, 201);
        });
    }

    // Pravila igre i stanja utakmice. Vraća odgovor s greškom ili null ako je sve u redu.
    private function checkRules(Utakmica $m, array $data, ?int $tokenId): ?JsonResponse
    {
        if ($m->status !== 'U_tijeku') {
            return $this->error('Utakmica nije u tijeku.', 'match_not_in_progress', 409);
        }

        // utakmicu vodi uređaj (token) koji ju je započeo
        if ($m->id_token_pokretanja !== null && $tokenId !== null && (int) $m->id_token_pokretanja !== $tokenId) {
            return $this->error('Utakmicu vodi drugi uređaj.', 'match_locked', 409);
        }

        $state = $this->stateService->build($m);

        if (! $state['quarter_open']) {
            return $this->error('Četvrtina je završena.', 'quarter_closed', 409);
        }

        if ((int) $data['quarter'] !== $state['current_quarter']) {
            throw ValidationException::withMessages([
                'quarter' => ['Četvrtina mora biti jednaka trenutnoj (' . $state['current_quarter'] . ').'],
            ]);
        }

        $player = collect($state[$data['team']]['players'])->firstWhere('player_id', (int) $data['player_id']);
        if (! $player) {
            throw ValidationException::withMessages([
                'player_id' => ['Igrač nije u sastavu ove ekipe.'],
            ]);
        }

        if ($player['is_disqualified']) {
            return $this->error('Igrač broj ' . $player['jersey_number'] . ' je isključen.', 'player_disqualified', 409);
        }

        if (! $player['on_court']) {
            return $this->error('Igrač broj ' . $player['jersey_number'] . ' nije na terenu.', 'player_not_on_court', 409);
        }

        return null;
    }

    private function isSame(Aktivnost $e, Utakmica $m, array $data, int $teamId): bool
    {
        return (int) $e->id_utakmica === (int) $m->id
            && $e->tip === self::TYPES[$data['type']]
            && (int) $e->id_igrac === (int) $data['player_id']
            && (int) $e->id_selekcija === $teamId
            && (int) $e->cetvrtina === (int) $data['quarter'];
    }

    // Odgovor: događaj + novo izvedeno stanje (EventCreatedResponse)
    private function respond(Aktivnost $e, Utakmica $m, int $status): JsonResponse
    {
        return response()->json([
            'data'  => $this->format($e, $m),
            'state' => $this->stateService->build($m),
        ], $status);
    }

    private function format(Aktivnost $e, Utakmica $m): array
    {
        return [
            'id'            => $e->id,
            'sequence'      => (int) $e->redni_broj,
            'type'          => array_search($e->tip, self::TYPES, true) ?: $e->tip,
            'team'          => (int) $e->id_selekcija === (int) $m->id_selekcija_domacin ? 'home' : 'away',
            'player_id'     => $e->id_igrac !== null ? (int) $e->id_igrac : null,
            'player_out_id' => $e->id_igrac_izlazi !== null ? (int) $e->id_igrac_izlazi : null,
            'coach_id'      => $e->id_trener !== null ? (int) $e->id_trener : null,
            'quarter'       => (int) $e->cetvrtina,
            'minute'        => $e->minuta !== null ? (int) $e->minuta : null,
            'is_undone'     => (bool) $e->ponisten,
            'created_at'    => Carbon::parse($e->kreirano)->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    private function error(string $message, string $code, int $status): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code], $status);
    }
}