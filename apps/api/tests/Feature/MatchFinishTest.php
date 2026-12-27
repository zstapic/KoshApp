<?php

namespace Tests\Feature;

use App\Models\Korisnik;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// KOSH-128 – POST /api/matches/{match}/finish (završetak i zaključavanje utakmice)
class MatchFinishTest extends TestCase
{
    use RefreshDatabase;

    private int $match;
    private int $scorer;
    private array $home = [];   // id-jevi igrača domaćina (prvih 5 su u petorci, zadnji je na klupi)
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
            for ($i = 1; $i <= 6; $i++) {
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
        }

        Sanctum::actingAs(Korisnik::find($this->scorer));
    }

    private function url(string $resource = 'finish', ?int $match = null): string
    {
        return '/api/matches/' . ($match ?? $this->match) . '/' . $resource;
    }

    // događaj izravno u bazu
    private function seedEvent(string $tip, int $quarter, ?string $team = null, bool $undone = false): void
    {
        DB::table('aktivnost')->insert([
            'id' => (string) Str::uuid(),
            'redni_broj' => (int) DB::table('aktivnost')->where('id_utakmica', $this->match)->max('redni_broj') + 1,
            'id_utakmica' => $this->match, 'tip' => $tip,
            'id_igrac' => $team ? $this->{$team}[0] : null,
            'id_selekcija' => $team ? $this->{$team . 'Team'} : null,
            'cetvrtina' => $quarter, 'kreirano' => now(), 'ponisten' => $undone,
        ]);
    }

    // odigrane četiri četvrtine, 5:2 za domaćina
    private function playMatch(): void
    {
        $this->seedEvent('Kos_3', 1, 'home');
        $this->seedEvent('Zavrsi_cetvrtinu', 1);
        $this->seedEvent('Kos_2', 2, 'away');
        $this->seedEvent('Zavrsi_cetvrtinu', 2);
        $this->seedEvent('Kos_2', 3, 'home');
        $this->seedEvent('Kos_3', 3, 'away', undone: true); // poništen, ne računa se
        $this->seedEvent('Zavrsi_cetvrtinu', 3);
        $this->seedEvent('Timeout', 4, 'home');
        $this->seedEvent('Zavrsi_cetvrtinu', 4);
    }

    private function assertNotFinished(string $status = 'U_tijeku'): void
    {
        $this->assertDatabaseHas('utakmica', [
            'id' => $this->match, 'status' => $status, 'zavrsetak' => null, 'rezultat_domacin' => null, 'rezultat_gost' => null,
        ]);
    }

    // ------------------------------------------------------------ uspješan završetak

    public function test_sprema_konacni_rezultat_i_vrijeme_servera(): void
    {
        $this->travelTo('2026-12-20 19:31:00');
        $this->playMatch();
        $this->getJson($this->url('state'))->assertJsonPath('data.can_finish', true)->assertJsonPath('data.winner', null);

        $this->postJson($this->url())
            ->assertOk()
            ->assertJsonPath('data.id', $this->match)
            ->assertJsonPath('data.status', 'finished')
            ->assertJsonPath('data.score', ['home' => 5, 'away' => 2])
            ->assertJsonPath('data.ended_at', '2026-12-20T19:31:00Z')
            ->assertJsonPath('state.status', 'finished')
            ->assertJsonPath('state.winner', 'home')
            ->assertJsonPath('state.can_finish', false);

        $this->assertDatabaseHas('utakmica', [
            'id' => $this->match, 'status' => 'Zavrsena', 'zavrsetak' => '2026-12-20 19:31:00',
            'rezultat_domacin' => 5, 'rezultat_gost' => 2,
        ]);
    }

    public function test_poslano_vrijeme_zavrsetka_sprema_se_u_utc(): void
    {
        $this->travelTo('2026-12-20 19:31:00');
        $this->playMatch();

        $this->postJson($this->url(), ['ended_at' => '2026-12-20T20:25:00+01:00'])
            ->assertOk()
            ->assertJsonPath('data.ended_at', '2026-12-20T19:25:00Z');

        $this->assertDatabaseHas('utakmica', ['id' => $this->match, 'zavrsetak' => '2026-12-20 19:25:00']);
    }

    public function test_ponovljeni_zahtjev_ne_mijenja_zavrsetak(): void
    {
        $this->travelTo('2026-12-20 19:31:00');
        $this->playMatch();
        $this->postJson($this->url())->assertOk();

        $this->travelTo('2026-12-20 19:40:00');
        $this->postJson($this->url())->assertOk()->assertJsonPath('data.ended_at', '2026-12-20T19:31:00Z');
    }

    public function test_moze_se_zavrsiti_nakon_produzetka(): void
    {
        $this->seedEvent('Kos_2', 4, 'home');
        $this->seedEvent('Kos_2', 4, 'away');
        $this->seedEvent('Zavrsi_cetvrtinu', 4);
        $this->seedEvent('Kos_1', 5, 'away');
        $this->seedEvent('Zavrsi_cetvrtinu', 5);

        $this->postJson($this->url())
            ->assertOk()
            ->assertJsonPath('data.score', ['home' => 2, 'away' => 3])
            ->assertJsonPath('state.winner', 'away');
    }

    // ------------------------------------------------------------ zaključavanje

    public function test_nakon_zavrsetka_nema_novih_dogadaja(): void
    {
        $this->playMatch();
        $this->postJson($this->url())->assertOk();
        $count = DB::table('aktivnost')->count();

        $events = [
            ['type' => 'score_2', 'team' => 'home', 'player_id' => $this->home[0]],
            ['type' => 'timeout', 'team' => 'away', 'minute' => 1],
            ['type' => 'quarter_end'],
        ];
        foreach ($events as $event) {
            foreach ([4, 5] as $quarter) {
                $this->postJson($this->url('events'), $event + ['id' => (string) Str::uuid(), 'quarter' => $quarter])
                    ->assertStatus(409)
                    ->assertJsonPath('code', 'match_not_in_progress');
            }
        }

        $this->assertDatabaseCount('aktivnost', $count);
    }

    // ------------------------------------------------------------ kad se ne može završiti

    public function test_zadnja_cetvrtina_mora_biti_zavrsena(): void
    {
        $this->seedEvent('Kos_2', 4, 'home');

        $this->postJson($this->url())
            ->assertStatus(409)
            ->assertJsonPath('code', 'match_cannot_finish')
            ->assertJsonPath('message', 'Zadnja četvrtina nije završena.');
        $this->assertNotFinished();
    }

    public function test_ne_moze_se_zavrsiti_prije_cetvrte_cetvrtine(): void
    {
        $this->seedEvent('Kos_2', 3, 'home');
        $this->seedEvent('Zavrsi_cetvrtinu', 3);

        $this->postJson($this->url())->assertStatus(409)->assertJsonPath('code', 'match_cannot_finish');
        $this->assertNotFinished();
    }

    public function test_izjednacena_utakmica_ide_u_produzetak(): void
    {
        $this->seedEvent('Kos_2', 4, 'home');
        $this->seedEvent('Kos_2', 4, 'away');
        $this->seedEvent('Zavrsi_cetvrtinu', 4);

        $this->postJson($this->url())
            ->assertStatus(409)
            ->assertJsonPath('code', 'match_cannot_finish')
            ->assertJsonPath('message', 'Rezultat je izjednačen, igra se produžetak.');
        $this->assertNotFinished();
    }

    public function test_utakmica_mora_biti_u_tijeku(): void
    {
        $this->playMatch();

        foreach (['Zakazana', 'Predana'] as $status) {
            DB::table('utakmica')->where('id', $this->match)->update(['status' => $status]);
            $this->postJson($this->url())->assertStatus(409)->assertJsonPath('code', 'match_not_in_progress');
            $this->assertNotFinished($status);
        }
    }

    public function test_neispravno_vrijeme_zavrsetka(): void
    {
        $this->travelTo('2026-12-20 19:31:00');
        $this->playMatch();
        DB::table('utakmica')->where('id', $this->match)->update(['pocetak' => '2026-12-20 18:02:00']);

        $invalid = [
            'nije datum',
            '2026-12-20T19:30:00',        // bez vremenske zone
            '2026-12-20T18:00:00Z',       // prije početka
            '2026-12-20T20:30:00Z',       // u budućnosti
        ];
        foreach ($invalid as $value) {
            $this->postJson($this->url(), ['ended_at' => $value])->assertUnprocessable()->assertJsonValidationErrors('ended_at');
        }
        $this->assertNotFinished();
    }

    // ------------------------------------------------------------ pristup

    public function test_nepostojeca_utakmica_je_404(): void
    {
        $this->postJson($this->url(match: 9999))->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    public function test_tudi_zapisnicar_i_admin_nemaju_pristup(): void
    {
        $this->playMatch();

        foreach (['drugi' => 'Zapisnicar', 'admin' => 'AdminSaveza'] as $name => $role) {
            $id = DB::table('korisnik')->insertGetId([
                'id_savez' => DB::table('savez')->value('id'), 'korisnicko_ime' => $name, 'lozinka_hash' => 'x', 'uloga' => $role,
            ]);
            Sanctum::actingAs(Korisnik::find($id));
            $this->postJson($this->url())->assertForbidden()->assertJsonPath('code', 'forbidden');
        }
        $this->assertNotFinished();
    }

    public function test_bez_prijave_je_401(): void
    {
        $this->app['auth']->forgetGuards();
        $this->postJson($this->url())->assertUnauthorized();
    }

    public function test_drugi_uredaj_ne_moze_zavrsiti(): void
    {
        $this->playMatch();
        $korisnik = Korisnik::find($this->scorer);
        $tokenA = $korisnik->createToken('tablet A');
        $tokenB = $korisnik->createToken('tablet B');
        DB::table('utakmica')->where('id', $this->match)->update(['id_token_pokretanja' => $tokenA->accessToken->id]);

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenB->plainTextToken)->postJson($this->url())->assertStatus(409)->assertJsonPath('code', 'match_locked');
        $this->assertNotFinished();

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenA->plainTextToken)->postJson($this->url())->assertOk();
    }
}
