<?php

namespace App\Services;

use App\Models\Aktivnost;
use App\Models\Utakmica;
use Illuminate\Support\Facades\DB;

// Iz neponištenih događaja izvodi stanje utakmice (rezultat, faulovi, timeouti, igrači na terenu).
class MatchStateService
{
    private const POINTS = ['Kos_1' => 1, 'Kos_2' => 2, 'Kos_3' => 3];
    private const PLAYER_FOULS = ['Osobna_P' => 'P', 'Tehnicka_T' => 'T', 'Nesportska_U' => 'U', 'Diskvalifikacijska_D' => 'D'];
    private const COACH_FOULS = ['Tehnicka_C' => 'C', 'Tehnicka_B' => 'B', 'Diskvalifikacijska_D' => 'D'];
    private const STATUS = ['Zakazana' => 'scheduled', 'U_tijeku' => 'in_progress', 'Zavrsena' => 'finished', 'Predana' => 'submitted'];

    public function build(Utakmica $m): array
    {
        $teams = ['home' => (int) $m->id_selekcija_domacin, 'away' => (int) $m->id_selekcija_gost];

        $events = Aktivnost::where('id_utakmica', $m->id)
            ->where('ponisten', false)
            ->orderBy('redni_broj')
            ->get();

        $lineup = DB::table('utakmica_sastav as s')
            ->join('igrac as i', 'i.id', '=', 's.id_igrac')
            ->where('s.id_utakmica', $m->id)
            ->select('s.id_igrac', 's.id_selekcija', 's.broj_dresa', 's.kapetan', 's.u_prvoj_petorci', 'i.ime', 'i.prezime', 'i.broj_licence')
            ->get();

        $coaches = DB::table('utakmica_trener as t')
            ->join('trener as r', 'r.id', '=', 't.id_trener')
            ->where('t.id_utakmica', $m->id)
            ->select('t.id_trener', 't.id_selekcija', 't.uloga', 'r.ime', 'r.prezime', 'r.broj_licence')
            ->get();

        $names = DB::table('selekcija')->whereIn('id', array_values($teams))->pluck('naziv', 'id');

        $playerTeam = $lineup->pluck('id_selekcija', 'id_igrac');
        $coachTeam = $coaches->pluck('id_selekcija', 'id_trener');

        $last = $events->last();
        $quarter = $last ? (int) $last->cetvrtina : 1;
        $quarterOpen = ! ($last && $last->tip === 'Zavrsi_cetvrtinu');

        // koja strana (home/away) pripada događaju
        $sideOf = function ($e) use ($teams, $playerTeam, $coachTeam) {
            $team = $e->id_selekcija ?? ($e->id_igrac ? ($playerTeam[$e->id_igrac] ?? null) : ($e->id_trener ? ($coachTeam[$e->id_trener] ?? null) : null));
            $team = $team !== null ? (int) $team : null;

            return $team === $teams['home'] ? 'home' : ($team === $teams['away'] ? 'away' : null);
        };

        $score = ['home' => 0, 'away' => 0];
        $byQuarter = [];
        $running = [];
        $points = [];   // bodovi po igraču
        $fouls = [];    // faulovi po igraču
        $coachFouls = [];
        $benchOut = ['players' => [], 'coaches' => []];   // osobe s klupe isključene (B glavnom treneru)
        $onCourt = [];
        $timeouts = ['home' => [], 'away' => []];
        $hcc = ['home' => [], 'away' => []];
        $teamFouls = ['home' => 0, 'away' => 0];
        // ekipni faulovi po četvrtinama (indeks 0 = 1. četvrtina); faulovi u produžecima broje se u 4. četvrtinu
        $teamFoulsByQuarter = ['home' => [0, 0, 0, 0], 'away' => [0, 0, 0, 0]];
        $entered = [];  // igrači koji su u igru ušli zamjenom

        foreach ($lineup as $p) {
            $onCourt[$p->id_igrac] = (bool) $p->u_prvoj_petorci;
        }

        foreach ($events as $e) {
            $side = $sideOf($e);
            $q = (int) $e->cetvrtina;
            $byQuarter[$q] ??= ['home' => 0, 'away' => 0];

            if (isset(self::POINTS[$e->tip]) && $side) {
                $pts = self::POINTS[$e->tip];
                $score[$side] += $pts;
                $byQuarter[$q][$side] += $pts;
                $points[$e->id_igrac] = ($points[$e->id_igrac] ?? 0) + $pts;
                $running[] = [
                    'event_id' => $e->id, 'sequence' => (int) $e->redni_broj, 'team' => $side,
                    'player_id' => $e->id_igrac ? (int) $e->id_igrac : null,
                    'jersey_number' => $e->id_igrac ? (int) ($lineup->firstWhere('id_igrac', $e->id_igrac)->broj_dresa ?? 0) : null,
                    'points' => $pts, 'home_score' => $score['home'], 'away_score' => $score['away'], 'quarter' => $q,
                ];
            } elseif ($e->id_igrac && isset(self::PLAYER_FOULS[$e->tip])) {
                $fouls[$e->id_igrac][] = ['event_id' => $e->id, 'type' => self::PLAYER_FOULS[$e->tip], 'quarter' => $q];
                // ekipni faulovi vrijede za četvrtinu u tijeku; nakon quarter_end počinju od nule
                if ($side && $quarterOpen && $q === $quarter) {
                    $teamFouls[$side]++;
                }
                if ($side) {
                    $teamFoulsByQuarter[$side][min($q, 4) - 1]++;
                }
            } elseif ($e->id_trener && isset(self::COACH_FOULS[$e->tip])) {
                $coachFouls[$e->id_trener][] = ['event_id' => $e->id, 'type' => self::COACH_FOULS[$e->tip], 'quarter' => $q];
                if ($e->tip === 'Tehnicka_B') {
                    if ($e->id_igrac) {
                        $benchOut['players'][$e->id_igrac] = true;
                    }
                    if ($e->id_pomocni_trener) {
                        $benchOut['coaches'][$e->id_pomocni_trener] = true;
                    }
                }
            } elseif ($e->tip === 'Zamjena') {
                if ($e->id_igrac_izlazi) {
                    $onCourt[$e->id_igrac_izlazi] = false;
                }
                if ($e->id_igrac) {
                    $onCourt[$e->id_igrac] = true;
                    $entered[$e->id_igrac] = true;
                }
            } elseif ($e->tip === 'Timeout' && $side) {
                $timeouts[$side][] = [
                    'event_id' => $e->id, 'number' => count($timeouts[$side]) + 1,
                    'quarter' => $q, 'minute' => $e->minuta !== null ? (int) $e->minuta : null,
                ];
            } elseif ($e->tip === 'HCC' && $side) {
                $hcc[$side][] = ['event_id' => $e->id, 'quarter' => $q, 'minute' => $e->minuta !== null ? (int) $e->minuta : null];
            }
        }

        // nakon quarter_end računa se za četvrtinu koja slijedi (npr. novo poluvrijeme)
        $timeoutQuarter = $quarterOpen ? $quarter : $quarter + 1;

        $teamState = function (string $side) use ($teams, $names, $score, $teamFouls, $teamFoulsByQuarter, $entered, $timeouts, $hcc, $lineup, $coaches, $points, $fouls, $coachFouls, $benchOut, $onCourt, $timeoutQuarter) {
            $id = $teams[$side];

            return [
                'club_team' => ['id' => $id, 'name' => $names[$id] ?? ''],
                'score' => $score[$side],
                'team_fouls_current_quarter' => $teamFouls[$side],
                'team_fouls_by_quarter' => $teamFoulsByQuarter[$side],
                'in_bonus' => $teamFouls[$side] >= 4, // TODO: potvrditi pravilo bonusa
                'timeouts' => $timeouts[$side],
                'timeouts_remaining' => $this->timeoutsRemaining($timeouts[$side], $timeoutQuarter),
                'hcc' => $hcc[$side],
                'players' => $lineup->where('id_selekcija', $id)->map(function ($p) use ($points, $fouls, $onCourt, $benchOut, $entered) {
                    $f = $fouls[$p->id_igrac] ?? [];

                    $fouls_by_category = array_count_values(array_column($f, 'type'));
                    $personal = $fouls_by_category['P'] ?? 0;
                    $technical = $fouls_by_category['T'] ?? 0;
                    $unsportsmanlike = $fouls_by_category['U'] ?? 0;
                    $disqualifying = $fouls_by_category['D'] ?? 0;
                    $total = $personal + $technical + $unsportsmanlike + $disqualifying;

                    $disqualified = $total >= 5
                        || $technical >= 2
                        || $unsportsmanlike >= 2
                        || ($technical >= 1 && $unsportsmanlike >= 1)
                        || $disqualifying >= 1
                        || isset($benchOut['players'][$p->id_igrac]);

                    return [
                        'player_id' => (int) $p->id_igrac, 'jersey_number' => (int) $p->broj_dresa,
                        'first_name' => $p->ime, 'last_name' => $p->prezime, 'is_captain' => (bool) $p->kapetan,
                        'license_number' => $p->broj_licence,
                        'is_starter' => (bool) $p->u_prvoj_petorci,
                        // ušao je u igru zamjenom (početna petorka je is_starter)
                        'entered_game' => isset($entered[$p->id_igrac]),
                        'points' => $points[$p->id_igrac] ?? 0, 'fouls' => $f, 'foul_count' => count($f),
                        'on_court' => ($onCourt[$p->id_igrac] ?? false) && ! $disqualified,
                        'is_disqualified' => $disqualified,
                    ];
                })->sortBy('jersey_number')->values()->all(),
                'coaches' => $coaches->where('id_selekcija', $id)->map(function ($c) use ($coachFouls, $benchOut) {
                    $f = $coachFouls[$c->id_trener] ?? [];
                    $types = array_count_values(array_column($f, 'type'));
                    
                    $c_count = $types['C'] ?? 0;
                    $b_count = $types['B'] ?? 0;
                    $disqualified = ($types['D'] ?? 0) >= 1
                        || $c_count >= 2
                        || $c_count + $b_count >= 3
                        || isset($benchOut['coaches'][$c->id_trener]);

                    return [
                        'coach_id' => (int) $c->id_trener, 'first_name' => $c->ime, 'last_name' => $c->prezime,
                        'license_number' => $c->broj_licence,
                        'role' => $c->uloga === 'Glavni' ? 'head' : 'assistant',
                        'fouls' => $f, 'is_disqualified' => $disqualified,
                    ];
                })->values()->all(),
            ];
        };

        ksort($byQuarter);
        $finished = in_array($m->status, ['Zavrsena', 'Predana'], true);

        return [
            'match_id' => (int) $m->id,
            'status' => self::STATUS[$m->status] ?? 'scheduled',
            'current_quarter' => $quarter,
            'is_overtime' => $quarter > 4,
            'quarter_open' => $quarterOpen,
            'can_finish' => $m->status === 'U_tijeku' && ! $quarterOpen && $quarter >= 4 && $score['home'] !== $score['away'],
            'score' => $score,
            'score_by_quarter' => array_map(
                fn ($q, $s) => ['quarter' => $q, 'home' => $s['home'], 'away' => $s['away'], 'is_finished' => $q < $quarter || ($q === $quarter && ! $quarterOpen)],
                array_keys($byQuarter), array_values($byQuarter)
            ),
            'winner' => $finished && $score['home'] !== $score['away'] ? ($score['home'] > $score['away'] ? 'home' : 'away') : null,
            'home' => $teamState('home'),
            'away' => $teamState('away'),
            'running_score' => $running,
            'last_sequence' => $last ? (int) $last->redni_broj : 0,
            // zadnji neponišteni događaj: samo njega je moguće poništiti (undo)
            'last_event' => $last ? [
                'id' => $last->id,
                'type' => MatchEventService::apiTypeOf($last->tip),
                'team' => $sideOf($last),
                'player_id' => $last->id_igrac !== null ? (int) $last->id_igrac : null,
                'player_out_id' => $last->id_igrac_izlazi !== null ? (int) $last->id_igrac_izlazi : null,
                'coach_id' => $last->id_trener !== null ? (int) $last->id_trener : null,
                'quarter' => (int) $last->cetvrtina,
                'minute' => $last->minuta !== null ? (int) $last->minuta : null,
            ] : null,
        ];
    }

    // Preostali timeouti u trenutnom razdoblju: 2 u prvoj polovici, 3 u drugoj, 1 po produžetku.
    // TODO: potvrditi pravilo s naručiteljem.
    private function timeoutsRemaining(array $timeouts, int $quarter): int
    {
        [$allowed, $from, $to] = match (true) {
            $quarter <= 2 => [2, 1, 2],
            $quarter <= 4 => [3, 3, 4],
            default => [1, $quarter, $quarter],
        };
        $used = count(array_filter($timeouts, fn ($t) => $t['quarter'] >= $from && $t['quarter'] <= $to));

        return max($allowed - $used, 0);
    }
}