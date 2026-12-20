<?php

namespace Tests\Feature;

use App\Models\Korisnik;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// KOSH-107 – POST /api/matches/{match}/events (koševi)
class MatchEventTest extends TestCase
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

    private function body(array $over = []): array
    {
        return array_merge([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => 'score_2',
            'team' => 'home',
            'player_id' => $this->home[0],
            'quarter' => 1,
        ], $over);
    }

    private function url(?int $match = null): string
    {
        return '/api/matches/' . ($match ?? $this->match) . '/events';
    }

    // ------------------------------------------------------------ uspješan zapis

    public function test_zapisuje_kos_i_vraca_dogadaj_i_stanje(): void
    {
        $body = $this->body(['type' => 'score_3']);

        $this->postJson($this->url(), $body)
            ->assertCreated()
            ->assertJsonPath('data.id', $body['id'])
            ->assertJsonPath('data.sequence', 1)
            ->assertJsonPath('data.type', 'score_3')
            ->assertJsonPath('data.team', 'home')
            ->assertJsonPath('data.player_id', $this->home[0])
            ->assertJsonPath('data.quarter', 1)
            ->assertJsonPath('data.is_undone', false)
            ->assertJsonPath('state.score.home', 3)
            ->assertJsonPath('state.score.away', 0)
            ->assertJsonPath('state.last_sequence', 1)
            ->assertJsonPath('state.running_score.0.points', 3);

        $this->assertDatabaseHas('aktivnost', [
            'id' => $body['id'], 'id_utakmica' => $this->match, 'tip' => 'Kos_3',
            'id_igrac' => $this->home[0], 'id_selekcija' => $this->homeTeam, 'cetvrtina' => 1, 'ponisten' => 0,
        ]);
    }

    public function test_gost_i_redni_brojevi_rastu(): void
    {
        $this->postJson($this->url(), $this->body(['type' => 'score_1']))->assertCreated()->assertJsonPath('data.sequence', 1);
        $this->postJson($this->url(), $this->body(['type' => 'score_2', 'team' => 'away', 'player_id' => $this->away[1]]))
            ->assertCreated()
            ->assertJsonPath('data.sequence', 2)
            ->assertJsonPath('data.team', 'away')
            ->assertJsonPath('state.score.home', 1)
            ->assertJsonPath('state.score.away', 2);
    }

    // ------------------------------------------------------------ idempotentnost

    public function test_ponovljeni_zahtjev_vraca_postojeci_dogadaj_bez_duplikata(): void
    {
        $body = $this->body();

        $this->postJson($this->url(), $body)->assertCreated();
        $this->postJson($this->url(), $body)
            ->assertOk()
            ->assertJsonPath('data.id', $body['id'])
            ->assertJsonPath('state.score.home', 2);

        $this->assertDatabaseCount('aktivnost', 1);
    }

    public function test_isti_id_s_drugim_sadrzajem_je_konflikt(): void
    {
        $body = $this->body();
        $this->postJson($this->url(), $body)->assertCreated();

        $this->postJson($this->url(), array_merge($body, ['type' => 'score_3']))
            ->assertStatus(409)
            ->assertJsonPath('code', 'event_id_conflict');

        $this->assertDatabaseCount('aktivnost', 1);
    }

    // ------------------------------------------------------------ pravila igre

    public function test_utakmica_mora_biti_u_tijeku(): void
    {
        DB::table('utakmica')->where('id', $this->match)->update(['status' => 'Zakazana']);

        $this->postJson($this->url(), $this->body())
            ->assertStatus(409)
            ->assertJsonPath('code', 'match_not_in_progress');
    }

    public function test_igrac_s_klupe_ne_moze_zabiljeziti_kos(): void
    {
        $this->postJson($this->url(), $this->body(['player_id' => $this->home[5]]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'player_not_on_court');
    }

    public function test_igrac_koji_je_usao_zamjenom_moze_zabiljeziti_kos(): void
    {
        DB::table('aktivnost')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'redni_broj' => 1, 'id_utakmica' => $this->match,
            'tip' => 'Zamjena', 'id_igrac' => $this->home[5], 'id_igrac_izlazi' => $this->home[0],
            'id_selekcija' => $this->homeTeam, 'cetvrtina' => 1, 'kreirano' => now(), 'ponisten' => false,
        ]);

        $this->postJson($this->url(), $this->body(['player_id' => $this->home[5]]))
            ->assertCreated()
            ->assertJsonPath('data.sequence', 2);

        $this->postJson($this->url(), $this->body(['player_id' => $this->home[0]]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'player_not_on_court');
    }

    public function test_iskljuceni_igrac_ne_moze_zabiljeziti_kos(): void
    {
        DB::table('aktivnost')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'redni_broj' => 1, 'id_utakmica' => $this->match,
            'tip' => 'Diskvalifikacijska_D', 'id_igrac' => $this->home[0], 'id_selekcija' => $this->homeTeam,
            'cetvrtina' => 1, 'kreirano' => now(), 'ponisten' => false,
        ]);

        $this->postJson($this->url(), $this->body())
            ->assertStatus(409)
            ->assertJsonPath('code', 'player_disqualified');
    }

    public function test_igrac_iz_druge_ekipe_je_neispravan(): void
    {
        $this->postJson($this->url(), $this->body(['team' => 'away', 'player_id' => $this->home[0]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('player_id');
    }

    public function test_cetvrtina_mora_biti_trenutna(): void
    {
        $this->postJson($this->url(), $this->body(['quarter' => 2]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quarter');
    }

    public function test_nakon_kraja_cetvrtine_nema_novih_koseva(): void
    {
        DB::table('aktivnost')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'redni_broj' => 1, 'id_utakmica' => $this->match,
            'tip' => 'Zavrsi_cetvrtinu', 'cetvrtina' => 1, 'kreirano' => now(), 'ponisten' => false,
        ]);

        $this->postJson($this->url(), $this->body())
            ->assertStatus(409)
            ->assertJsonPath('code', 'quarter_closed');
    }

    public function test_ponisteni_dogadaji_ne_blokiraju_i_redni_broj_se_ne_ponavlja(): void
    {
        DB::table('aktivnost')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'redni_broj' => 1, 'id_utakmica' => $this->match,
            'tip' => 'Kos_2', 'id_igrac' => $this->home[0], 'id_selekcija' => $this->homeTeam,
            'cetvrtina' => 1, 'kreirano' => now(), 'ponisten' => true,
        ]);

        $this->postJson($this->url(), $this->body())
            ->assertCreated()
            ->assertJsonPath('data.sequence', 2)
            ->assertJsonPath('state.score.home', 2);
    }

    // ------------------------------------------------------------ validacija

    public function test_validacija_obaveznih_polja(): void
    {
        // bez tipa se ne zna koja su polja obavezna
        $this->postJson($this->url(), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id', 'type', 'team', 'quarter']);

        // s tipom koša obavezan je i player_id
        $this->postJson($this->url(), ['type' => 'score_2'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id', 'team', 'player_id', 'quarter']);
    }

    public function test_validacija_vrijednosti_i_suvisnih_polja(): void
    {
        $this->postJson($this->url(), $this->body(['id' => 'nije-uuid']))->assertJsonValidationErrors('id');
        $this->postJson($this->url(), $this->body(['type' => 'foul_personal']))->assertJsonValidationErrors('type');
        $this->postJson($this->url(), $this->body(['team' => 'ostali']))->assertJsonValidationErrors('team');
        $this->postJson($this->url(), $this->body(['minute' => 3]))->assertJsonValidationErrors('minute');
        $this->postJson($this->url(), $this->body(['coach_id' => 1]))->assertJsonValidationErrors('coach_id');
        $this->postJson($this->url(), $this->body(['player_out_id' => 1]))->assertJsonValidationErrors('player_out_id');

        $this->assertDatabaseCount('aktivnost', 0);
    }

    // ------------------------------------------------------------ pristup

    public function test_nepostojeca_utakmica_je_404(): void
    {
        $this->postJson($this->url(9999), $this->body())->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    public function test_tudi_zapisnicar_nema_pristup(): void
    {
        $drugi = DB::table('korisnik')->insertGetId([
            'id_savez' => 1, 'korisnicko_ime' => 'drugi', 'lozinka_hash' => 'x', 'uloga' => 'Zapisnicar',
        ]);
        Sanctum::actingAs(Korisnik::find($drugi));

        $this->postJson($this->url(), $this->body())->assertForbidden()->assertJsonPath('code', 'forbidden');
        $this->assertDatabaseCount('aktivnost', 0);
    }

    public function test_admin_ne_moze_upisivati_dogadaje(): void
    {
        $admin = DB::table('korisnik')->insertGetId([
            'id_savez' => 1, 'korisnicko_ime' => 'admin', 'lozinka_hash' => 'x', 'uloga' => 'AdminSaveza',
        ]);
        Sanctum::actingAs(Korisnik::find($admin));

        $this->postJson($this->url(), $this->body())->assertForbidden();
    }

    public function test_bez_prijave_je_401(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', '')->postJson($this->url(), $this->body())->assertUnauthorized();
    }

    // ------------------------------------------------------------ zaključavanje na uređaj

    public function test_drugi_uredaj_ne_moze_upisivati(): void
    {
        $korisnik = Korisnik::find($this->scorer);
        $tokenA = $korisnik->createToken('tablet A');
        $tokenB = $korisnik->createToken('tablet B');
        DB::table('utakmica')->where('id', $this->match)->update(['id_token_pokretanja' => $tokenA->accessToken->id]);

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenB->plainTextToken)->postJson($this->url(), $this->body())
            ->assertStatus(409)
            ->assertJsonPath('code', 'match_locked');

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenA->plainTextToken)->postJson($this->url(), $this->body())->assertCreated();
    }
}