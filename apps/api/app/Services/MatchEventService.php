<?php

namespace App\Services;

use App\Models\Aktivnost;
use App\Models\Utakmica;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Novi tip događaja: dodati redak u TYPES. Ako koristi postojeću skupinu (npr. 'player'),
// to je sve. Za novu skupinu vidi docs/dodavanje-novih-dogadaja.md.
class MatchEventService
{
    // tip u API-ju => ['tip' => tip u bazi, 'group' => skupina koja određuje polja i provjere]
    //   player  = događaj igrača na terenu: team + player_id (koš, faul igrača)
    //   coach = faul glavnog trenera (C): team + coach_id
    //   bench = B glavnom treneru (tehnički klupe ili diskvalifikacija osobe s klupe): team + coach_id (glavni trener)
    //           + po želji player_id (igrač s klupe) ILI assistant_coach_id (pomoćni trener) koji je isključen
    //   disqualifying = D faul: team + player_id (igrač) ILI coach_id (glavni trener)
    //   timeout = timeout ekipe: team + minute (1-10)
    //   hcc     = challenge glavnog trenera: team + coach_id + minute (1-10)
    //   substitution = zamjena: team + player_id (ulazi) + player_out_id (izlazi)
    //   quarter_end = kraj četvrtine: samo quarter (bez ekipe, igrača i minute)
    private const TYPES = [
        'score_1' => ['tip' => 'Kos_1', 'group' => 'player'],
        'score_2' => ['tip' => 'Kos_2', 'group' => 'player'],
        'score_3' => ['tip' => 'Kos_3', 'group' => 'player'],
        'foul_personal' => ['tip' => 'Osobna_P', 'group' => 'player'],
        'foul_technical' => ['tip' => 'Tehnicka_T', 'group' => 'player'],
        'foul_unsportsmanlike' => ['tip' => 'Nesportska_U', 'group' => 'player'],
        'foul_disqualifying' => ['tip' => 'Diskvalifikacijska_D', 'group' => 'disqualifying'],
        'foul_coach_technical' => ['tip' => 'Tehnicka_C', 'group' => 'coach'],
        'foul_bench_technical' => ['tip' => 'Tehnicka_B', 'group' => 'bench'],
        'timeout' => ['tip' => 'Timeout', 'group' => 'timeout'],
        'HCC' => ['tip' => 'HCC', 'group' => 'hcc'],
        'substitution' => ['tip' => 'Zamjena', 'group' => 'substitution'],
        'quarter_end' => ['tip' => 'Zavrsi_cetvrtinu', 'group' => 'quarter_end'],
    ];

    public function __construct(private MatchStateService $stateService)
    {
    }

    // Pravila validacije zahtjeva (oblik podataka, prema OpenAPI specu EventInput).
    // Ovise o tipu događaja: tip određuje koja su polja obavezna, a koja zabranjena.
    public function rules(?string $type = null): array
    {
        $base = [
            'id'      => ['required', 'uuid'],
            'type'    => ['required', Rule::in(array_keys(self::TYPES))],
            'quarter' => ['required', 'integer', 'min:1'],
        ];

        $team = ['required', Rule::in(['home', 'away'])];
        $no = ['prohibited'];

        $group = self::TYPES[$type]['group'] ?? null;

        $rules = match ($group) {
            'player' => [
                'team'          => $team,
                'player_id'     => ['required', 'integer'],
                'player_out_id' => $no,
                'coach_id'      => $no,
                'minute'        => $no,
            ],
            'disqualifying' => [
                'team'          => $team,
                'player_id'     => ['nullable', 'required_without:coach_id', 'integer'],
                'coach_id'      => ['nullable', 'required_without:player_id', 'prohibits:player_id', 'integer'],
                'player_out_id' => $no,
                'minute'        => $no,
            ],
            'coach' => [
                'team'          => $team,
                'coach_id'      => ['required', 'integer'],
                'player_id'     => $no,
                'player_out_id' => $no,
                'minute'        => $no,
            ],
            // B se uvijek upisuje glavnom treneru. Ako je B zbog diskvalifikacije osobe s klupe,
            // šalje se i ta osoba (igrač ili pomoćni trener), da se zna tko mora napustiti klupu.
            'bench' => [
                'team'               => $team,
                'coach_id'           => ['required', 'integer'],
                'player_id'          => ['nullable', 'integer', 'prohibits:assistant_coach_id'],
                'assistant_coach_id' => ['nullable', 'integer'],
                'player_out_id'      => $no,
                'minute'             => $no,
            ],
            'timeout' => [
                'team'          => $team,
                'minute'        => ['required', 'integer', 'between:1,10'],
                'player_id'     => $no,
                'player_out_id' => $no,
                'coach_id'      => $no,
            ],
            'hcc' => [
                'team'          => $team,
                'coach_id'      => ['required', 'integer'],
                'minute'        => ['required', 'integer', 'between:1,10'],
                'player_id'     => $no,
                'player_out_id' => $no,
            ],
            // player_out_id nije uvijek obavezan (vidi checkSubstitution), pa se tamo provjerava
            'substitution' => [
                'team'          => $team,
                'player_id'     => ['required', 'integer'],
                'player_out_id' => ['nullable', 'integer'],
                'coach_id'      => $no,
                'minute'        => $no,
            ],
            'quarter_end' => [
                'team'          => $no,
                'player_id'     => $no,
                'player_out_id' => $no,
                'coach_id'      => $no,
                'minute'        => $no,
            ],
            // nepoznat tip: pravilo 'type' gore ga već odbija
            default => ['team' => $team],
        };

        // isključenog pomoćnog trenera prima samo 'bench'
        if ($group !== 'bench') {
            $rules['assistant_coach_id'] = $no;
        }

        return $base + $rules;
    }

    public function record(Utakmica $utakmica, array $data, ?int $tokenId): JsonResponse
    {
        return DB::transaction(function () use ($utakmica, $data, $tokenId) {
            // zaključavanje retka utakmice da se redni brojevi događaja ne preklope
            $m = Utakmica::lockForUpdate()->find($utakmica->id);
            $teamId = isset($data['team'])
                ? (int) ($data['team'] === 'home' ? $m->id_selekcija_domacin : $m->id_selekcija_gost)
                : null;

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
                'id'              => $data['id'],
                'redni_broj'      => (int) Aktivnost::where('id_utakmica', $m->id)->max('redni_broj') + 1,
                'id_utakmica'     => $m->id,
                'tip'             => self::TYPES[$data['type']]['tip'],
                'id_igrac'        => $data['player_id'] ?? null,
                'id_trener'       => $data['coach_id'] ?? null,
                'id_pomocni_trener' => $data['assistant_coach_id'] ?? null,
                'id_igrac_izlazi' => $data['player_out_id'] ?? null,
                'id_selekcija'    => $teamId,
                'cetvrtina'       => $data['quarter'],
                'minuta'          => $data['minute'] ?? null,
                'kreirano'        => now(),
                'ponisten'        => false,
            ])->save();

            return $this->respond($event, $m, 201);
        });
    }

    // Poništavanje događaja (KOSH-126). Poništiti se može samo zadnji neponišteni događaj,
    // jer bi poništavanje događaja usred utakmice moglo napraviti nedosljedno stanje
    // (npr. faul igraču koji je ušao zamjenom koju smo poništili). Događaj ostaje u tablici
    // s oznakom ponisten te vremenom i korisnikom poništenja, a stanje se ponovno izvodi iz ostalih.
    // Ponovljeni zahtjev za isti događaj je siguran: vraća stanje i ne poništava sljedeći događaj.
    public function undo(Utakmica $utakmica, string $eventId, int $userId, ?int $tokenId): JsonResponse
    {
        return DB::transaction(function () use ($utakmica, $eventId, $userId, $tokenId) {
            // isto zaključavanje kao pri upisu, da se undo i novi događaj ne preklope
            $m = Utakmica::lockForUpdate()->find($utakmica->id);

            $event = Aktivnost::where('id_utakmica', $m->id)->where('id', $eventId)->first();
            if (! $event) {
                return $this->error('Događaj nije pronađen.', 'event_not_found', 404);
            }

            if ($event->ponisten) {
                return $this->respond($event, $m, 200);
            }

            if ($m->status !== 'U_tijeku') {
                return $this->error('Utakmica nije u tijeku.', 'match_not_in_progress', 409);
            }

            if ($error = $this->checkDevice($m, $tokenId)) {
                return $error;
            }

            $lastSequence = (int) Aktivnost::where('id_utakmica', $m->id)->where('ponisten', false)->max('redni_broj');
            if ((int) $event->redni_broj !== $lastSequence) {
                return $this->error('Može se poništiti samo zadnji događaj.', 'not_last_event', 409);
            }

            $event->forceFill([
                'ponisten'          => true,
                'ponisten_u'        => now(),
                'ponistio_korisnik' => $userId,
            ])->save();

            return $this->respond($event, $m, 200);
        });
    }

    // Utakmicu vodi uređaj (token) koji ju je započeo.
    private function checkDevice(Utakmica $m, ?int $tokenId): ?JsonResponse
    {
        if ($m->id_token_pokretanja !== null && $tokenId !== null && (int) $m->id_token_pokretanja !== $tokenId) {
            return $this->error('Utakmicu vodi drugi uređaj.', 'match_locked', 409);
        }

        return null;
    }

    // Pravila igre i stanja utakmice. Vraća odgovor s greškom ili null ako je sve u redu.
    private function checkRules(Utakmica $m, array $data, ?int $tokenId): ?JsonResponse
    {
        if ($m->status !== 'U_tijeku') {
            return $this->error('Utakmica nije u tijeku.', 'match_not_in_progress', 409);
        }

        if ($error = $this->checkDevice($m, $tokenId)) {
            return $error;
        }

        $state = $this->stateService->build($m);
        $group = self::TYPES[$data['type']]['group'];

        if ($error = $this->checkQuarter($state, $data, $group)) {
            return $error;
        }

        // provjere specifične za skupinu događaja
        return match ($group) {
            'player'  => $this->checkPlayer($state, $data),
            'disqualifying' => isset($data['coach_id'])
                ? $this->checkCoach($state, $data)
                : $this->checkPlayer($state, $data),
            'coach'   => $this->checkCoach($state, $data),
            'bench'   => $this->checkBench($state, $data),
            'timeout' => $this->checkTimeout($state, $data),
            'hcc'     => $this->checkHcc($state, $data),
            'substitution' => $this->checkSubstitution($state, $data),
            'quarter_end' => null,
        };
    }

    // Četvrtina u koju se upisuje događaj.
    // - Otvorena četvrtina: događaj mora biti u trenutnoj četvrtini.
    // - Završena četvrtina (nakon quarter_end): nova četvrtina počinje prvim događajem
    //   u četvrtini N+1. Iza 4. četvrtine ili produžetka to je moguće samo ako je rezultat
    //   izjednačen, inače se utakmica može samo završiti (match_must_finish).
    private function checkQuarter(array $state, array $data, string $group): ?JsonResponse
    {
        $quarter = (int) $data['quarter'];
        $current = $state['current_quarter'];

        if ($state['quarter_open']) {
            if ($quarter !== $current) {
                throw ValidationException::withMessages([
                    'quarter' => ['Četvrtina mora biti jednaka trenutnoj (' . $current . ').'],
                ]);
            }

            return null;
        }

        if ($group === 'quarter_end' && $quarter === $current + 1) {
            return $this->error(
                'Četvrtina ' . $quarter . ' nema nijedan događaj. Upišite barem jedan događaj prije završetka četvrtine.',
                'quarter_closed',
                409
            );
        }

        if ($group === 'quarter_end' || $quarter === $current) {
            return $this->error('Četvrtina ' . $current . ' je već završena.', 'quarter_closed', 409);
        }

        if ($quarter !== $current + 1) {
            throw ValidationException::withMessages([
                'quarter' => ['Sljedeća četvrtina je ' . ($current + 1) . '.'],
            ]);
        }

        if ($current >= 4 && $state['score']['home'] !== $state['score']['away']) {
            return $this->error('Rezultat nije izjednačen, utakmica se mora završiti.', 'match_must_finish', 409);
        }

        return null;
    }

    // Skupina 'player': igrač je u sastavu ekipe, nije isključen i na terenu je.
    private function checkPlayer(array $state, array $data): ?JsonResponse
    {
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

    private function checkCoach(array $state, array $data): ?JsonResponse
    {
        $coach = collect($state[$data['team']]['coaches'])->firstWhere('coach_id', (int) $data['coach_id']);
        if (! $coach) {
            throw ValidationException::withMessages([
                'coach_id' => ['Trener nije upisan za ovu ekipu.'],
            ]);
        }
 
        if ($coach['role'] !== 'head') {
            throw ValidationException::withMessages([
                'coach_id' => ['Faul se upisuje glavnom treneru.'],
            ]);
        }
 
        if ($coach['is_disqualified']) {
            return $this->error('Trener ' . $coach['last_name'] . ' je isključen.', 'coach_disqualified', 409);
        }
 
        return null;
    }

    // Skupina 'bench': glavni trener prima B, a osoba s klupe (ako je poslana) mora biti
    // igrač koji nije na terenu ili pomoćni trener iste ekipe, i još nije isključena.
    private function checkBench(array $state, array $data): ?JsonResponse
    {
        if ($error = $this->checkCoach($state, $data)) {
            return $error;
        }

        $team = $state[$data['team']];

        if (isset($data['player_id'])) {
            $player = collect($team['players'])->firstWhere('player_id', (int) $data['player_id']);
            if (! $player) {
                throw ValidationException::withMessages([
                    'player_id' => ['Igrač nije u sastavu ove ekipe.'],
                ]);
            }
            if ($player['is_disqualified']) {
                return $this->error('Igrač ' . $player['last_name'] . ' je isključen.', 'player_disqualified', 409);
            }
            if ($player['on_court']) {
                return $this->error('Igrač je na terenu, faul se upisuje igraču.', 'player_on_court', 409);
            }
        }

        if (isset($data['assistant_coach_id'])) {
            $assistant = collect($team['coaches'])->firstWhere('coach_id', (int) $data['assistant_coach_id']);
            if (! $assistant || $assistant['role'] !== 'assistant') {
                throw ValidationException::withMessages([
                    'assistant_coach_id' => ['Trener nije pomoćni trener ove ekipe.'],
                ]);
            }
            if ($assistant['is_disqualified']) {
                return $this->error('Trener ' . $assistant['last_name'] . ' je isključen.', 'coach_disqualified', 409);
            }
        }

        return null;
    }

    //skupina 'substitution': izlazi igrac s terena, ulazi igrac s klupe (iste ekipe)
    //ako je ekipa na terenu ostala bez igraca (npr. nakon 5. faula), igrac samo ulazi i player_out_id nije potreban
    //inace je obavezan, da na terenu ostane 5 igraca
    private function checkSubstitution(array $state, array $data): ?JsonResponse
    {
        $players = collect($state[$data['team']]['players']);
        $in = $players->firstWhere('player_id', (int) $data['player_id']);
        if (! $in) {
            throw ValidationException::withMessages([
                'player_id' => ['Igrač nije u sastavu ove ekipe.'],
            ]);
        }

        $outId = $data['player_out_id'] ?? null;
        $out = null;
        if ($outId !== null) {
            if ((int) $outId === (int) $data['player_id']) {
                throw ValidationException::withMessages([
                    'player_out_id' => ['Igrač ne može zamijeniti samog sebe.'],
                ]);
            }
            $out = $players->firstWhere('player_id', (int) $outId);
            if (! $out) {
                throw ValidationException::withMessages([
                    'player_out_id' => ['Igrač nije u sastavu ove ekipe.'],
                ]);
            }
        }

        $onCourt = $players->where('on_court', true)->count();
        if ($out === null && $onCourt >= 5) {
            throw ValidationException::withMessages([
                'player_out_id' => ['Igrač koji izlazi je obavezan (na terenu je već 5 igrača).'],
            ]);
        }

        if ($in['is_disqualified']) {
            return $this->error('Igrač broj ' . $in['jersey_number'] . ' je isključen.', 'player_disqualified', 409);
        }

        if ($in['on_court']) {
            return $this->error('Igrač broj ' . $in['jersey_number'] . ' je već na terenu.', 'player_already_on_court', 409);
        }

        if ($out !== null && ! $out['on_court']) {
            return $this->error('Igrač broj ' . $out['jersey_number'] . ' nije na terenu.', 'player_not_on_court', 409);
        }

        return null;
    }

    // Skupina timeout: 2 u prvom poluvremenu, 3 u drugom (najviše 2 od njih
    // u zadnje 2:00 četvrte četvrtine, tj. u 9. i 10. minuti), 1 po produžetku.
    private function checkTimeout(array $state, array $data): ?JsonResponse
    {
        $team = $state[$data['team']];

        $this->checkOvertimeMinute($data);

        if ($team['timeouts_remaining'] <= 0) {
            return $this->error('Ekipa je iskoristila sve timeoute.', 'timeout_limit_reached', 409);
        }

        // zadnje 2:00 četvrte četvrtine: najviše 2 timeouta (3. se ne smije potrošiti tek na kraju)
        if ((int) $data['quarter'] === 4 && (int) $data['minute'] >= 9) {
            $late = count(array_filter(
                $team['timeouts'],
                fn ($t) => $t['quarter'] === 4 && $t['minute'] !== null && $t['minute'] >= 9
            ));
            if ($late >= 2) {
                return $this->error('Ekipa je iskoristila oba timeouta dopuštena u zadnje 2 minute.', 'timeout_limit_reached', 409);
            }
        }

        return null;
    }

    // Skupina 'hcc': glavni trener te ekipe, jedan challenge po utakmici.
    private function checkHcc(array $state, array $data): ?JsonResponse
    {
        $this->checkOvertimeMinute($data);

        $team = $state[$data['team']];

        $coach = collect($team['coaches'])->firstWhere('coach_id', (int) $data['coach_id']);
        if (! $coach || $coach['role'] !== 'head') {
            throw ValidationException::withMessages([
                'coach_id' => ['Trener nije glavni trener ove ekipe.'],
            ]);
        }

        if (count($team['hcc']) >= 1) {
            return $this->error('Ekipa je već iskoristila HCC.', 'hcc_limit_reached', 409);
        }

        return null;
    }

    // produžetak traje 5 minuta
    private function checkOvertimeMinute(array $data): void
    {
        if ((int) $data['quarter'] >= 5 && (int) $data['minute'] > 5) {
            throw ValidationException::withMessages([
                'minute' => ['Produžetak traje 5 minuta, minuta mora biti između 1 i 5.'],
            ]);
        }
    }

    private function isSame(Aktivnost $e, Utakmica $m, array $data, ?int $teamId): bool
    {
        return (int) $e->id_utakmica === (int) $m->id
            && $e->tip === self::TYPES[$data['type']]['tip']
            && $this->sameId($e->id_igrac, $data['player_id'] ?? null)
            && $this->sameId($e->id_trener, $data['coach_id'] ?? null)
            && $this->sameId($e->id_pomocni_trener, $data['assistant_coach_id'] ?? null)
            && $this->sameId($e->id_igrac_izlazi, $data['player_out_id'] ?? null)
            && $this->sameId($e->id_selekcija, $teamId)
            && $this->sameId($e->minuta, $data['minute'] ?? null)
            && (int) $e->cetvrtina === (int) $data['quarter'];
    }

    private function sameId(mixed $a, mixed $b): bool
    {
        return ($a === null ? null : (int) $a) === ($b === null ? null : (int) $b);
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
            'type'          => $this->apiType($e->tip),
            'team'          => $e->id_selekcija === null ? null : ((int) $e->id_selekcija === (int) $m->id_selekcija_domacin ? 'home' : 'away'),
            'player_id'     => $e->id_igrac !== null ? (int) $e->id_igrac : null,
            'player_out_id' => $e->id_igrac_izlazi !== null ? (int) $e->id_igrac_izlazi : null,
            'coach_id'      => $e->id_trener !== null ? (int) $e->id_trener : null,
            'assistant_coach_id' => $e->id_pomocni_trener !== null ? (int) $e->id_pomocni_trener : null,
            'quarter'       => (int) $e->cetvrtina,
            'minute'        => $e->minuta !== null ? (int) $e->minuta : null,
            'is_undone'     => (bool) $e->ponisten,
            'undone_at'     => $e->ponisten_u !== null ? Carbon::parse($e->ponisten_u)->utc()->format('Y-m-d\TH:i:s\Z') : null,
            'undone_by'     => $e->ponistio_korisnik !== null ? (int) $e->ponistio_korisnik : null,
            'created_at'    => Carbon::parse($e->kreirano)->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    // tip u bazi (Kos_2) => tip u API-ju (score_2)
    private function apiType(string $tip): string
    {
        return self::apiTypeOf($tip);
    }

    // isto, dostupno i stanju utakmice (last_event)
    public static function apiTypeOf(string $tip): string
    {
        foreach (self::TYPES as $api => $def) {
            if ($def['tip'] === $tip) {
                return $api;
            }
        }

        return $tip;
    }

    private function error(string $message, string $code, int $status): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code], $status);
    }
}