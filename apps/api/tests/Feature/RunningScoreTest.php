<?php

namespace Tests\Feature;

use App\Models\Korisnik;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// KOSH-110 – tijek rezultata (running_score i score_by_quarter) u GET /api/matches/{match}/state
class RunningScoreTest extends TestCase
{
    use RefreshDatabase;

    private int $match;
    private int $scorer;
    private array $home = [];   // id-jevi igrača domaćina (petorka)
    private array $away = [];
    private int $homeTeam;
    private int $awayTeam;

    protected function setUp(): void
    {
        parent::setUp();

        $savez = DB::table('savez')->insertGetId(['naziv' => 'KS']);
        $kat = DB::table('kategorija')->insertGetId(['naziv' => 'U14', 'max_dob' => 14, 'id_savez' => $savez]);
        $sezona = DB::table('sezona')->insertGetId(['naziv' => '2026/27', 'godina_pocetka' => 2026, 'godina_zavrsetka' => 2027, 'id_savez' => $savez]);
        $liga = DB::table('liga')->insertGetId(['naziv' => 'Liga', 'id_kategorija' => $kat, 'id_savez' => $savez]);
        $izdanje = DB::table('izdanje_lige')->insertGetId(['id_liga' => $liga, 'id_sezona' => $sezona]);

        $klubA = DB::table('klub')->insertGetId(['naziv' => 'KK A', 'id_savez' => $savez]);
        $klubB = DB::table('klub')->insertGetId(['naziv' => 'KK B', 'id_savez' => $savez]);
        $this->homeTeam = DB::table('selekcija')->insertGetId(['naziv' => 'KK A U14', 'id_klub' => $klubA, 'id_kategorija' => $kat]);
        $this->awayTeam = DB::table('selekcija')->insertGetId(['naziv' => 'KK B U14', 'id_klub' => $klubB, 'id_kategorija' => $kat]);

        $this->scorer = DB::table('korisnik')->insertGetId([
            'id_savez' => $savez, 'korisnicko_ime' => 'zapisnicar', 'lozinka_hash' => 'x', 'uloga' => 'Zapisnicar',
        ]);

        $this->match = DB::table('utakmica')->insertGetId([
            'broj_utakmice' => 1, 'id_izdanje_lige' => $izdanje,
            'id_selekcija_domacin' => $this->homeTeam, 'id_selekcija_gost' => $this->awayTeam,
            'datum_vrijeme' => '2026-12-20 18:00:00', 'id_zapisnicar' => $this->scorer, 'status' => 'U_tijeku',
        ]);

        foreach ([[$klubA, $this->homeTeam, 'home'], [$klubB, $this->awayTeam, 'away']] as [$klub, $team, $side]) {
            for ($i = 1; $i <= 5; $i++) {
                $id = DB::table('igrac')->insertGetId([
                    'ime' => "Ime$i", 'prezime' => "Prezime$side$i", 'datum_rodenja' => '2012-01-01',
                    'broj_licence' => "$side-$i", 'id_klub' => $klub,
                ]);
                $this->{$side}[] = $id;
                DB::table('utakmica_sastav')->insert([
                    'id_utakmica' => $this->match, 'id_igrac' => $id, 'id_selekcija' => $team,
                    'broj_dresa' => $i + 3, 'kapetan' => $i === 1, 'u_prvoj_petorci' => true,
                ]);
            }
        }

        Sanctum::actingAs(Korisnik::find($this->scorer));
    }

    private function url(string $resource = 'state'): string
    {
        return '/api/matches/' . $this->match . '/' . $resource;
    }

    private function state(): array
    {
        return $this->getJson($this->url())->assertOk()->json('data');
    }

    // koš preko API-ja; vraća polje "state" iz odgovora
    private function score(string $team, int $points, int $quarter = 1, int $player = 0): array
    {
        return $this->postJson($this->url('events'), [
            'id' => (string) Str::uuid(),
            'type' => "score_$points",
            'team' => $team,
            'player_id' => $this->{$team}[$player],
            'quarter' => $quarter,
        ])->assertCreated()->json('state');
    }

    // događaj izravno u bazu (kraj četvrtine POST /events još ne podržava)
    private function seedEvent(array $over): string
    {
        $id = (string) Str::uuid();
        DB::table('aktivnost')->insert(array_merge([
            'id' => $id,
            'redni_broj' => (int) DB::table('aktivnost')->where('id_utakmica', $this->match)->max('redni_broj') + 1,
            'id_utakmica' => $this->match, 'cetvrtina' => 1, 'kreirano' => now(), 'ponisten' => false,
        ], $over));

        return $id;
    }

    private function endQuarter(int $quarter): string
    {
        return $this->seedEvent(['tip' => 'Zavrsi_cetvrtinu', 'cetvrtina' => $quarter]);
    }

    private function undo(string $eventId): void
    {
        DB::table('aktivnost')->where('id', $eventId)->update(['ponisten' => true]);
    }

    // koševi kroz dvije četvrtine: 1. četvrtina 5:3, 2. četvrtina 1:2
    private function playTwoQuarters(): void
    {
        $this->score('home', 2);
        $this->score('away', 3);
        $this->score('home', 3);
        $this->endQuarter(1);
        // prvi događaj nove četvrtine ide izravno u bazu jer je POST nakon kraja četvrtine zatvoren
        $this->seedEvent([
            'tip' => 'Kos_1', 'id_igrac' => $this->home[0], 'id_selekcija' => $this->homeTeam, 'cetvrtina' => 2,
        ]);
        $this->score('away', 2, 2);
    }

    // ------------------------------------------------------------ tijek rezultata

    public function test_tijek_je_prazan_prije_prvog_kosa(): void
    {
        $state = $this->state();

        $this->assertSame([], $state['running_score']);
        $this->assertSame([], $state['score_by_quarter']);
        $this->assertSame(['home' => 0, 'away' => 0], $state['score']);
    }

    public function test_kosevi_obje_ekipe_idu_redom_a_novi_je_na_kraju(): void
    {
        $shots = [['home', 1], ['away', 2], ['home', 3], ['away', 1], ['home', 2], ['away', 3]];
        $expected = [];
        $total = ['home' => 0, 'away' => 0];

        foreach ($shots as $i => [$team, $points]) {
            $state = $this->score($team, $points, 1, 1);

            $total[$team] += $points;
            $expected[] = [
                'sequence' => $i + 1, 'team' => $team, 'player_id' => $this->{$team}[1], 'jersey_number' => 5,
                'points' => $points, 'home_score' => $total['home'], 'away_score' => $total['away'], 'quarter' => 1,
            ];

            // dosadašnji unosi ostaju isti, a novi je zadnji
            $actual = array_map(fn ($r) => array_diff_key($r, ['event_id' => 1]), $state['running_score']);
            $this->assertSame($expected, $actual);
        }

        // GET /state vraća isto stanje kao zadnji POST /events
        $this->assertSame($state, $this->state());
    }

    public function test_zbroj_bodova_odgovara_rezultatu(): void
    {
        $this->playTwoQuarters();
        $state = $this->state();

        $running = collect($state['running_score']);
        $last = $running->last();

        $this->assertSame(['home' => 6, 'away' => 5], $state['score']);
        foreach (['home', 'away'] as $side) {
            $this->assertSame($state['score'][$side], $running->where('team', $side)->sum('points'));
            $this->assertSame($state['score'][$side], $last[$side . '_score']);
        }
    }

    // ------------------------------------------------------------ rezultat po četvrtinama

    public function test_zbroj_po_cetvrtinama_odgovara_rezultatu(): void
    {
        $this->playTwoQuarters();
        $state = $this->state();

        $this->assertSame([
            ['quarter' => 1, 'home' => 5, 'away' => 3, 'is_finished' => true],
            ['quarter' => 2, 'home' => 1, 'away' => 2, 'is_finished' => false],
        ], $state['score_by_quarter']);

        foreach (['home', 'away'] as $side) {
            $this->assertSame($state['score'][$side], array_sum(array_column($state['score_by_quarter'], $side)));
        }
    }

    public function test_cetvrtina_je_zavrsena_tek_nakon_kraja_cetvrtine(): void
    {
        $state = $this->score('home', 2);
        $this->assertFalse($state['score_by_quarter'][0]['is_finished']);
        $this->assertFalse($this->state()['score_by_quarter'][0]['is_finished']);

        $this->endQuarter(1);

        $this->assertSame(
            [['quarter' => 1, 'home' => 2, 'away' => 0, 'is_finished' => true]],
            $this->state()['score_by_quarter']
        );
    }

    // ------------------------------------------------------------ poništeni događaji

    public function test_ponisteni_kos_se_ne_racuna(): void
    {
        $this->score('home', 2);
        $undone = $this->score('away', 3)['running_score'][1]['event_id'];
        $this->score('home', 1);
        $this->undo($undone);

        $state = $this->state();

        $this->assertSame([1, 3], array_column($state['running_score'], 'sequence'));
        $this->assertNotContains($undone, array_column($state['running_score'], 'event_id'));
        $this->assertSame(['home' => 3, 'away' => 0], $state['score']);
        $this->assertSame(3, $state['running_score'][1]['home_score']);
        $this->assertSame(0, $state['running_score'][1]['away_score']);
        $this->assertSame(
            [['quarter' => 1, 'home' => 3, 'away' => 0, 'is_finished' => false]],
            $state['score_by_quarter']
        );
    }

    public function test_ponisteni_kraj_cetvrtine_se_ne_racuna(): void
    {
        $this->score('home', 2);
        $end = $this->endQuarter(1);
        $this->assertTrue($this->state()['score_by_quarter'][0]['is_finished']);

        $this->undo($end);

        $this->assertFalse($this->state()['score_by_quarter'][0]['is_finished']);
    }

    // ------------------------------------------------------------ pristup

    public function test_tudi_zapisnicar_nema_pristup(): void
    {
        $drugi = DB::table('korisnik')->insertGetId([
            'id_savez' => DB::table('savez')->value('id'), 'korisnicko_ime' => 'drugi', 'lozinka_hash' => 'x', 'uloga' => 'Zapisnicar',
        ]);
        Sanctum::actingAs(Korisnik::find($drugi));

        $this->getJson($this->url())->assertForbidden()->assertJsonPath('code', 'forbidden');
    }

    public function test_bez_prijave_je_401(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson($this->url())->assertUnauthorized();
    }
}
