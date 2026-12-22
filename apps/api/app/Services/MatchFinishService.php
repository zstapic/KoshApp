<?php

namespace App\Services;

use App\Models\Utakmica;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Završetak utakmice: sprema konačni rezultat (izveden iz događaja) i vrijeme završetka.
// Status Zavrsena zaključava utakmicu jer se događaji upisuju samo dok je U_tijeku.
class MatchFinishService
{
    // koliko sat tableta smije žuriti u odnosu na server
    private const CLOCK_TOLERANCE_MINUTES = 5;

    public function __construct(private MatchStateService $stateService)
    {
    }

    public function rules(): array
    {
        return [
            // ISO 8601 s vremenskom zonom (npr. 2026-11-14T18:31:00Z), da vrijeme bude jednoznačno
            'ended_at' => ['nullable', 'string', 'date', 'regex:/T.+(Z|[+-]\d{2}:\d{2})$/'],
        ];
    }

    public function finish(Utakmica $utakmica, ?string $endedAt, ?int $tokenId): JsonResponse
    {
        return DB::transaction(function () use ($utakmica, $endedAt, $tokenId) {
            // isto zaključavanje kao pri upisu događaja, da događaj ne uđe usred završetka
            $m = Utakmica::lockForUpdate()->find($utakmica->id);

            // ponovljeni zahtjev (npr. nakon prekida veze) vraća već spremljeni završetak
            if ($m->status === 'Zavrsena') {
                return $this->respond($m);
            }

            if ($m->status !== 'U_tijeku') {
                return $this->error('Utakmica nije u tijeku.', 'match_not_in_progress');
            }

            // utakmicu vodi uređaj (token) koji ju je započeo
            if ($m->id_token_pokretanja !== null && $tokenId !== null && (int) $m->id_token_pokretanja !== $tokenId) {
                return $this->error('Utakmicu vodi drugi uređaj.', 'match_locked');
            }

            $state = $this->stateService->build($m);

            if ($state['quarter_open'] || $state['current_quarter'] < 4) {
                return $this->error('Zadnja četvrtina nije završena.', 'match_cannot_finish');
            }

            if (! $state['can_finish']) {
                return $this->error('Rezultat je izjednačen, igra se produžetak.', 'match_cannot_finish');
            }

            $m->update([
                'status'           => 'Zavrsena',
                'zavrsetak'        => $this->endTime($m, $endedAt),
                'rezultat_domacin' => $state['score']['home'],
                'rezultat_gost'    => $state['score']['away'],
            ]);

            return $this->respond($m);
        });
    }

    // Vrijeme završetka u UTC-u; ako nije poslano, trenutno vrijeme servera.
    private function endTime(Utakmica $m, ?string $endedAt): Carbon
    {
        if ($endedAt === null) {
            return now();
        }

        $end = Carbon::parse($endedAt)->utc();

        if ($end->gt(now()->addMinutes(self::CLOCK_TOLERANCE_MINUTES))) {
            throw ValidationException::withMessages(['ended_at' => ['Vrijeme završetka ne može biti u budućnosti.']]);
        }

        if ($m->pocetak !== null && $end->lt(Carbon::parse($m->pocetak))) {
            throw ValidationException::withMessages(['ended_at' => ['Vrijeme završetka ne može biti prije početka utakmice.']]);
        }

        return $end;
    }

    private function respond(Utakmica $m): JsonResponse
    {
        return response()->json([
            'data' => [
                'id'         => (int) $m->id,
                'status'     => 'finished',
                'score'      => ['home' => (int) $m->rezultat_domacin, 'away' => (int) $m->rezultat_gost],
                'started_at' => $this->iso($m->pocetak),
                'ended_at'   => $this->iso($m->zavrsetak),
            ],
            'state' => $this->stateService->build($m),
        ]);
    }

    private function iso(mixed $time): ?string
    {
        return $time !== null ? Carbon::parse($time)->utc()->format('Y-m-d\TH:i:s\Z') : null;
    }

    private function error(string $message, string $code): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code], 409);
    }
}
