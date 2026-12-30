<?php

namespace Tests\Feature;

use App\Models\Korisnik;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// KOSH-131 – dodatna polja stanja za classic prikaz u GET /api/matches/{match}/state:
// team_fouls_by_quarter, is_starter, entered_game i license_number
class MatchStateFieldsTest extends TestCase
{
    use RefreshDatabase;

    private int $match;
    private array $home = [];   // id-jevi igrača domaćina: prvih 5 je u petorci, zadnja 2 na klupi
    private array $away = [];
    private int $homeTeam;
    private int $awayTeam;
    private int $headCoach;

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

        $scorer = DB::table('korisnik')->insertGetId([
            'id_savez' => $savez, 'korisnicko_ime' => 'zapisnicar', 'lozinka_hash' => 'x', 'uloga' => 'Zapisnicar',
        ]);

        $this->match = DB::table('utakmica')->insertGetId([
            'broj_utakmice' => 1, 'id_izdanje_lige' => $izdanje,
            'id_selekcija_domacin' => $this->homeTeam, 'id_selekcija_gost' => $this->awayTeam,
            'datum_vrijeme' => '2026-12-20 18:00:00', 'id_zapisnicar' => $scorer, 'status' => 'U_tijeku',
        ]);

        foreach ([[$klubA, $this->homeTeam, 'home'], [$klubB, $this->awayTeam, 'away']] as [$klub, $team, $side]) {
            for ($i = 1; $i <= 7; $i++) {
                $id = DB::table('igrac')->insertGetId([
                    'ime' => "Ime$i", 'prezime' => "Prezime$side$i", 'datum_rodenja' => '2012-01-01',
                    'broj_licence' => "$side-$i", 'id_klub' => $klub,
                ]);
                $this->{$side}[] = $id;
                DB::table('utakmica_sastav')->insert([
                    'id_utakmica' => $this->match, 'id_igrac' => $id, 'id_selekcija' => $team,
                    'broj_dresa' => $i + 3, 'kapetan' => $i === 1, 'u_prvoj_petorci' => $i <= 5,
                ]);
            }

            $coach = DB::table('trener')->insertGetId([
                'ime' => 'Trener', 'prezime' => "Glavni$side", 'broj_licence' => "T-$side", 'id_klub' => $klub,
            ]);
            DB::table('utakmica_trener')->insert([
                'id_utakmica' => $this->match, 'id_selekcija' => $team, 'id_trener' => $coach, 'uloga' => 'Glavni',
            ]);
            if ($side === 'home') {
                $this->headCoach = $coach;
            }
        }

        Sanctum::actingAs(Korisnik::find($scorer));
    }

    private function state(): array
    {
        return $this->getJson('/api/matches/' . $this->match . '/state')->assertOk()->json('data');
    }

    // događaj izravno u bazu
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

    private function foul(string $side, int $player, int $quarter, string $type = 'Osobna_P'): string
    {
        return $this->seedEvent([
            'tip' => $type, 'id_igrac' => $this->{$side}[$player],
            'id_selekcija' => $side === 'home' ? $this->homeTeam : $this->awayTeam, 'cetvrtina' => $quarter,
        ]);
    }

    private function substitution(int $in, int $out, int $quarter = 1): string
    {
        return $this->seedEvent([
            'tip' => 'Zamjena', 'id_igrac' => $this->home[$in], 'id_igrac_izlazi' => $this->home[$out],
            'id_selekcija' => $this->homeTeam, 'cetvrtina' => $quarter,
        ]);
    }

    private function undo(string $eventId): void
    {
        DB::table('aktivnost')->where('id', $eventId)->update(['ponisten' => true]);
    }

    private function igrac(array $state, string $side, int $index): array
    {
        return collect($state[$side]['players'])->firstWhere('player_id', $this->{$side}[$index]);
    }

    // ------------------------------------------------------------ ekipni faulovi po četvrtinama

    public function test_faulovi_po_cetvrtinama_su_nula_prije_prvog_faula(): void
    {
        $state = $this->state();

        $this->assertSame([0, 0, 0, 0], $state['home']['team_fouls_by_quarter']);
        $this->assertSame([0, 0, 0, 0], $state['away']['team_fouls_by_quarter']);
    }

    public function test_faulovi_po_cetvrtinama_broje_se_po_ekipi_i_cetvrtini(): void
    {
        $this->foul('home', 0, 1);
        $this->foul('home', 1, 1);
        $this->foul('home', 0, 2);
        $this->foul('away', 2, 3, 'Tehnicka_T');   // faul igrača (i tehnički) je ekipni faul
        $this->foul('home', 3, 4, 'Nesportska_U');

        $state = $this->state();

        $this->assertSame([2, 1, 0, 1], $state['home']['team_fouls_by_quarter']);
        $this->assertSame([0, 0, 1, 0], $state['away']['team_fouls_by_quarter']);
    }

    public function test_faulovi_u_produzecima_broje_se_u_cetvrtu_cetvrtinu(): void
    {
        $this->foul('home', 0, 4);
        $this->foul('home', 1, 5);
        $this->foul('home', 2, 6);

        $this->assertSame([0, 0, 0, 3], $this->state()['home']['team_fouls_by_quarter']);
    }

    public function test_ponisteni_faul_i_faul_trenera_se_ne_broje(): void
    {
        $this->foul('home', 0, 1);
        $ponisten = $this->foul('home', 1, 1);
        $this->undo($ponisten);
        $this->seedEvent([
            'tip' => 'Tehnicka_C', 'id_trener' => $this->headCoach, 'id_selekcija' => $this->homeTeam, 'cetvrtina' => 1,
        ]);

        $this->assertSame([1, 0, 0, 0], $this->state()['home']['team_fouls_by_quarter']);
    }

    public function test_faulovi_trenutne_cetvrtine_ostaju_nepromijenjeni(): void
    {
        $this->foul('home', 0, 1);
        $this->foul('home', 1, 1);

        $state = $this->state();

        $this->assertSame(2, $state['home']['team_fouls_current_quarter']);
        $this->assertSame([2, 0, 0, 0], $state['home']['team_fouls_by_quarter']);
    }

    // ------------------------------------------------------------ početna petorka i ulazak u igru

    public function test_is_starter_prati_pocetnu_petorku(): void
    {
        $state = $this->state();

        foreach (['home', 'away'] as $side) {
            foreach (range(0, 6) as $i) {
                $this->assertSame($i < 5, $this->igrac($state, $side, $i)['is_starter'], "$side igrač $i");
            }
        }
    }

    public function test_entered_game_je_false_dok_nitko_ne_udje_zamjenom(): void
    {
        $state = $this->state();

        foreach (range(0, 6) as $i) {
            $this->assertFalse($this->igrac($state, 'home', $i)['entered_game'], "igrač $i");
        }
    }

    public function test_entered_game_postaje_true_za_igraca_koji_je_usao_zamjenom(): void
    {
        $this->substitution(5, 0);

        $state = $this->state();

        $this->assertTrue($this->igrac($state, 'home', 5)['entered_game']);
        $this->assertFalse($this->igrac($state, 'home', 6)['entered_game']);
        // onaj koji je izašao nije "ušao", a ostaje u početnoj petorci
        $this->assertFalse($this->igrac($state, 'home', 0)['entered_game']);
        $this->assertTrue($this->igrac($state, 'home', 0)['is_starter']);
        // druga ekipa nije dirana
        $this->assertFalse($this->igrac($state, 'away', 5)['entered_game']);
    }

    public function test_ponistena_zamjena_ne_znaci_da_je_igrac_usao(): void
    {
        $zamjena = $this->substitution(5, 0);
        $this->undo($zamjena);

        $this->assertFalse($this->igrac($this->state(), 'home', 5)['entered_game']);
    }

    // ------------------------------------------------------------ broj licence

    public function test_broj_licence_igraca_i_trenera(): void
    {
        $state = $this->state();

        $this->assertSame('home-1', $this->igrac($state, 'home', 0)['license_number']);
        $this->assertSame('away-7', $this->igrac($state, 'away', 6)['license_number']);
        $this->assertSame('T-home', $state['home']['coaches'][0]['license_number']);
        $this->assertSame('T-away', $state['away']['coaches'][0]['license_number']);
    }

    public function test_postojeca_polja_stanja_ostaju(): void
    {
        $player = $this->igrac($this->state(), 'home', 0);

        foreach (['player_id', 'jersey_number', 'first_name', 'last_name', 'is_captain', 'points', 'fouls', 'foul_count', 'on_court', 'is_disqualified'] as $key) {
            $this->assertArrayHasKey($key, $player);
        }
    }
}