<?php

namespace Tests\Feature;

use App\Models\Korisnik;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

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
        $this->postJson($this->url(), $this->body(['type' => 'nepoznat_tip']))->assertJsonValidationErrors('type');
        $this->postJson($this->url(), $this->body(['team' => 'ostali']))->assertJsonValidationErrors('team');
        $this->postJson($this->url(), $this->body(['minute' => 3]))->assertJsonValidationErrors('minute');
        $this->postJson($this->url(), $this->body(['coach_id' => 1]))->assertJsonValidationErrors('coach_id');
        $this->postJson($this->url(), $this->body(['player_out_id' => 1]))->assertJsonValidationErrors('player_out_id');

        $this->assertDatabaseCount('aktivnost', 0);
    }

    // ------------------------------------------------------------ timeout

    private function timeoutBody(array $over = []): array
    {
        return array_merge([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => 'timeout',
            'team' => 'home',
            'quarter' => 1,
            'minute' => 7,
        ], $over);
    }

    // zapisuje timeout ekipe izravno u bazu (za pripremu testova pravila)
    private function seedTimeouts(int $team, int $quarter, int $count, int $minute = 3): void
    {
        for ($i = 0; $i < $count; $i++) {
            DB::table('aktivnost')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'redni_broj' => (int) DB::table('aktivnost')->where('id_utakmica', $this->match)->max('redni_broj') + 1,
                'id_utakmica' => $this->match, 'tip' => 'Timeout', 'id_selekcija' => $team,
                'cetvrtina' => $quarter, 'minuta' => $minute, 'kreirano' => now(), 'ponisten' => false,
            ]);
        }
    }

    // zadnji događaj u četvrtini $quarter, da je ona trenutna
    private function startQuarter(int $quarter): void
    {
        DB::table('aktivnost')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'redni_broj' => (int) DB::table('aktivnost')->where('id_utakmica', $this->match)->max('redni_broj') + 1,
            'id_utakmica' => $this->match, 'tip' => 'Kos_2', 'id_igrac' => $this->home[0], 'id_selekcija' => $this->homeTeam,
            'cetvrtina' => $quarter, 'kreirano' => now(), 'ponisten' => false,
        ]);
    }

    public function test_zapisuje_timeout_s_minutom(): void
    {
        $body = $this->timeoutBody();

        $this->postJson($this->url(), $body)
            ->assertCreated()
            ->assertJsonPath('data.type', 'timeout')
            ->assertJsonPath('data.team', 'home')
            ->assertJsonPath('data.player_id', null)
            ->assertJsonPath('data.minute', 7)
            ->assertJsonPath('state.home.timeouts.0.minute', 7)
            ->assertJsonPath('state.home.timeouts.0.quarter', 1)
            ->assertJsonPath('state.home.timeouts_remaining', 1)
            ->assertJsonPath('state.away.timeouts_remaining', 2);

        $this->assertDatabaseHas('aktivnost', [
            'id' => $body['id'], 'tip' => 'Timeout', 'id_selekcija' => $this->homeTeam,
            'id_igrac' => null, 'minuta' => 7, 'cetvrtina' => 1,
        ]);
    }

    public function test_ponovljeni_timeout_vraca_postojeci_bez_duplikata(): void
    {
        $body = $this->timeoutBody();

        $this->postJson($this->url(), $body)->assertCreated();
        $this->postJson($this->url(), $body)->assertOk()->assertJsonPath('data.id', $body['id']);

        $this->assertDatabaseCount('aktivnost', 1);
    }

    public function test_isti_id_s_drugom_minutom_je_konflikt(): void
    {
        $body = $this->timeoutBody();

        $this->postJson($this->url(), $body)->assertCreated();
        $this->postJson($this->url(), array_merge($body, ['minute' => 8]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'event_id_conflict');
    }

    public function test_timeout_validacija(): void
    {
        // minuta je obavezna
        $this->postJson($this->url(), $this->timeoutBody(['minute' => null]))->assertJsonValidationErrors('minute');
        $this->postJson($this->url(), array_diff_key($this->timeoutBody(), ['minute' => 1]))->assertJsonValidationErrors('minute');
        // raspon 1-10
        $this->postJson($this->url(), $this->timeoutBody(['minute' => 0]))->assertJsonValidationErrors('minute');
        $this->postJson($this->url(), $this->timeoutBody(['minute' => 11]))->assertJsonValidationErrors('minute');
        // ekipa je obavezna
        $this->postJson($this->url(), array_diff_key($this->timeoutBody(), ['team' => 1]))->assertJsonValidationErrors('team');
        // igrač i trener nisu dopušteni
        $this->postJson($this->url(), $this->timeoutBody(['player_id' => $this->home[0]]))->assertJsonValidationErrors('player_id');
        $this->postJson($this->url(), $this->timeoutBody(['coach_id' => 1]))->assertJsonValidationErrors('coach_id');

        $this->assertDatabaseCount('aktivnost', 0);
    }

    public function test_treci_timeout_u_prvom_poluvremenu_je_odbijen(): void
    {
        $this->seedTimeouts($this->homeTeam, 1, 1);
        $this->startQuarter(2);
        $this->seedTimeouts($this->homeTeam, 2, 1);

        $this->postJson($this->url(), $this->timeoutBody(['quarter' => 2]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'timeout_limit_reached');

        // druga ekipa još ima svoja dva
        $this->postJson($this->url(), $this->timeoutBody(['quarter' => 2, 'team' => 'away']))->assertCreated();
    }

    public function test_timeouti_se_ne_prenose_u_drugo_poluvrijeme(): void
    {
        // domaćin je u prvom poluvremenu potrošio oba, u drugom ima 3 nova
        $this->seedTimeouts($this->homeTeam, 1, 2);
        $this->startQuarter(3);

        $this->postJson($this->url(), $this->timeoutBody(['quarter' => 3]))
            ->assertCreated()
            ->assertJsonPath('state.home.timeouts_remaining', 2);
    }

    public function test_cetvrti_timeout_u_drugom_poluvremenu_je_odbijen(): void
    {
        $this->seedTimeouts($this->homeTeam, 3, 2);
        $this->startQuarter(4);
        $this->seedTimeouts($this->homeTeam, 4, 1, 3);

        $this->postJson($this->url(), $this->timeoutBody(['quarter' => 4, 'minute' => 5]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'timeout_limit_reached');
    }

    public function test_u_zadnje_dvije_minute_cetvrte_najvise_dva_timeouta(): void
    {
        $this->startQuarter(4);
        // dva timeouta u 9. i 10. minuti, ukupno 2 od 3 iskorištena
        $this->seedTimeouts($this->homeTeam, 4, 2, 9);

        // treći je dopušten ukupnim limitom, ali ne u zadnje 2:00
        $this->postJson($this->url(), $this->timeoutBody(['quarter' => 4, 'minute' => 10]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'timeout_limit_reached');

        // ranije u četvrtini još je dopušten
        $this->postJson($this->url(), $this->timeoutBody(['quarter' => 4, 'minute' => 5]))->assertCreated();
    }

    public function test_jedan_timeout_po_produzetku(): void
    {
        $this->startQuarter(5);

        $this->postJson($this->url(), $this->timeoutBody(['quarter' => 5, 'minute' => 2]))
            ->assertCreated()
            ->assertJsonPath('state.home.timeouts_remaining', 0);

        $this->postJson($this->url(), $this->timeoutBody(['quarter' => 5, 'minute' => 4]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'timeout_limit_reached');
    }

    public function test_u_produzetku_minuta_timeouta_je_najvise_5(): void
    {
        $this->startQuarter(5);

        $this->postJson($this->url(), $this->timeoutBody(['quarter' => 5, 'minute' => 6]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('minute');

        $this->postJson($this->url(), $this->timeoutBody(['quarter' => 5, 'minute' => 5]))->assertCreated();
    }

    public function test_timeout_nije_moguc_ako_utakmica_nije_u_tijeku(): void
    {
        DB::table('utakmica')->where('id', $this->match)->update(['status' => 'Zakazana']);

        $this->postJson($this->url(), $this->timeoutBody())
            ->assertStatus(409)
            ->assertJsonPath('code', 'match_not_in_progress');
    }

    // ------------------------------------------------------------ zamjena

    private function subBody(array $over = []): array
    {
        return array_merge([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => 'substitution',
            'team' => 'home',
            'player_id' => $this->home[5],       // s klupe
            'player_out_id' => $this->home[0],   // s terena
            'quarter' => 1,
        ], $over);
    }

    private function onCourt(array $state, string $team): array
    {
        return collect($state[$team]['players'])->where('on_court', true)->pluck('player_id')->all();
    }

    // isključuje igrača (D faul) izravno u bazi
    private function disqualify(int $player, int $team): void
    {
        DB::table('aktivnost')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'redni_broj' => (int) DB::table('aktivnost')->where('id_utakmica', $this->match)->max('redni_broj') + 1,
            'id_utakmica' => $this->match, 'tip' => 'Diskvalifikacijska_D', 'id_igrac' => $player,
            'id_selekcija' => $team, 'cetvrtina' => 1, 'kreirano' => now(), 'ponisten' => false,
        ]);
    }

    public function test_zapisuje_zamjenu_i_mijenja_igrace_na_terenu(): void
    {
        $body = $this->subBody();

        $response = $this->postJson($this->url(), $body)
            ->assertCreated()
            ->assertJsonPath('data.type', 'substitution')
            ->assertJsonPath('data.team', 'home')
            ->assertJsonPath('data.player_id', $this->home[5])
            ->assertJsonPath('data.player_out_id', $this->home[0])
            ->assertJsonPath('data.minute', null);

        $onCourt = $this->onCourt($response->json('state'), 'home');
        $this->assertCount(5, $onCourt);
        $this->assertContains($this->home[5], $onCourt);
        $this->assertNotContains($this->home[0], $onCourt);

        // druga ekipa je nepromijenjena
        $this->assertCount(5, $this->onCourt($response->json('state'), 'away'));

        $this->assertDatabaseHas('aktivnost', [
            'id' => $body['id'], 'tip' => 'Zamjena', 'id_igrac' => $this->home[5],
            'id_igrac_izlazi' => $this->home[0], 'id_selekcija' => $this->homeTeam,
        ]);
    }

    public function test_ponovljena_zamjena_vraca_postojecu_bez_duplikata(): void
    {
        $body = $this->subBody();

        $this->postJson($this->url(), $body)->assertCreated();
        $this->postJson($this->url(), $body)->assertOk()->assertJsonPath('data.id', $body['id']);

        $this->assertDatabaseCount('aktivnost', 1);
    }

    public function test_isti_id_zamjene_s_drugim_igracem_je_konflikt(): void
    {
        $body = $this->subBody();

        $this->postJson($this->url(), $body)->assertCreated();
        $this->postJson($this->url(), array_merge($body, ['player_out_id' => $this->home[1]]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'event_id_conflict');
    }

    public function test_igrac_koji_je_izasao_moze_se_vratiti(): void
    {
        $this->postJson($this->url(), $this->subBody())->assertCreated();

        $this->postJson($this->url(), $this->subBody(['player_id' => $this->home[0], 'player_out_id' => $this->home[5]]))
            ->assertCreated()
            ->assertJsonPath('data.sequence', 2);
    }

    public function test_igrac_koji_ulazi_ne_smije_biti_vec_na_terenu(): void
    {
        $this->postJson($this->url(), $this->subBody(['player_id' => $this->home[1]]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'player_already_on_court');
    }

    public function test_igrac_koji_izlazi_mora_biti_na_terenu(): void
    {
        // home[0] je isključen pa nije na terenu, a navodi se kao igrač koji izlazi
        $this->disqualify($this->home[0], $this->homeTeam);

        $this->postJson($this->url(), $this->subBody())
            ->assertStatus(409)
            ->assertJsonPath('code', 'player_not_on_court');
    }

    public function test_iskljuceni_igrac_ne_moze_uci(): void
    {
        $this->disqualify($this->home[5], $this->homeTeam);

        $this->postJson($this->url(), $this->subBody())
            ->assertStatus(409)
            ->assertJsonPath('code', 'player_disqualified');
    }

    public function test_bez_igraca_koji_izlazi_zamjena_nije_dopustena_kad_je_na_terenu_5(): void
    {
        $this->postJson($this->url(), array_diff_key($this->subBody(), ['player_out_id' => 1]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('player_out_id');

        $this->postJson($this->url(), $this->subBody(['player_out_id' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('player_out_id');

        $this->assertDatabaseCount('aktivnost', 0);
    }

    public function test_nakon_iskljucenja_igrac_moze_uci_bez_igraca_koji_izlazi(): void
    {
        // domaćin ima 4 na terenu nakon isključenja
        $this->disqualify($this->home[0], $this->homeTeam);

        $response = $this->postJson($this->url(), array_diff_key($this->subBody(), ['player_out_id' => 1]))
            ->assertCreated()
            ->assertJsonPath('data.player_out_id', null);

        $onCourt = $this->onCourt($response->json('state'), 'home');
        $this->assertCount(5, $onCourt);
        $this->assertContains($this->home[5], $onCourt);
        $this->assertNotContains($this->home[0], $onCourt);
    }

    public function test_zamjena_s_manje_od_5_na_terenu_dopusta_i_igraca_koji_izlazi(): void
    {
        $this->disqualify($this->home[0], $this->homeTeam);

        $this->postJson($this->url(), $this->subBody(['player_out_id' => $this->home[1]]))
            ->assertCreated();
    }

    public function test_igrac_iz_druge_ekipe_je_neispravan_u_zamjeni(): void
    {
        $this->postJson($this->url(), $this->subBody(['player_id' => $this->away[5]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('player_id');

        $this->postJson($this->url(), $this->subBody(['player_out_id' => $this->away[0]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('player_out_id');
    }

    public function test_igrac_ne_moze_zamijeniti_samog_sebe(): void
    {
        $this->postJson($this->url(), $this->subBody(['player_id' => $this->home[0], 'player_out_id' => $this->home[0]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('player_out_id');
    }

    public function test_zamjena_validacija_polja(): void
    {
        $this->postJson($this->url(), $this->subBody(['minute' => 3]))->assertJsonValidationErrors('minute');
        $this->postJson($this->url(), $this->subBody(['coach_id' => 1]))->assertJsonValidationErrors('coach_id');
        $this->postJson($this->url(), array_diff_key($this->subBody(), ['player_id' => 1]))->assertJsonValidationErrors('player_id');
        $this->postJson($this->url(), array_diff_key($this->subBody(), ['team' => 1]))->assertJsonValidationErrors('team');

        $this->assertDatabaseCount('aktivnost', 0);
    }

    public function test_zamjena_nije_moguca_nakon_kraja_cetvrtine(): void
    {
        DB::table('aktivnost')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'redni_broj' => 1, 'id_utakmica' => $this->match,
            'tip' => 'Zavrsi_cetvrtinu', 'cetvrtina' => 1, 'kreirano' => now(), 'ponisten' => false,
        ]);

        $this->postJson($this->url(), $this->subBody())
            ->assertStatus(409)
            ->assertJsonPath('code', 'quarter_closed');
    }

    public function test_zamijenjeni_igrac_ne_moze_zabiljeziti_kos_a_novi_moze(): void
    {
        $this->postJson($this->url(), $this->subBody())->assertCreated();

        $this->postJson($this->url(), $this->body(['player_id' => $this->home[0]]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'player_not_on_court');

        $this->postJson($this->url(), $this->body(['player_id' => $this->home[5]]))->assertCreated();
    }

    // ------------------------------------------------------------ HCC

    private function hccBody(int $coach, array $over = []): array
    {
        return array_merge([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => 'HCC',
            'team' => 'home',
            'coach_id' => $coach,
            'quarter' => 1,
            'minute' => 7,
        ], $over);
    }

    public function test_zapisuje_hcc(): void
    {
        $coach = $this->seedCoach($this->homeTeam);
        $body = $this->hccBody($coach);

        $this->postJson($this->url(), $body)
            ->assertCreated()
            ->assertJsonPath('data.type', 'HCC')
            ->assertJsonPath('data.coach_id', $coach)
            ->assertJsonPath('state.home.hcc.0.quarter', 1)
            ->assertJsonPath('state.home.hcc.0.minute', 7);

        $this->assertDatabaseHas('aktivnost', [
            'id' => $body['id'], 'tip' => 'HCC', 'id_trener' => $coach,
            'id_selekcija' => $this->homeTeam, 'minuta' => 7, 'cetvrtina' => 1,
        ]);
    }

    public function test_drugi_hcc_iste_ekipe_je_odbijen(): void
    {
        $coach = $this->seedCoach($this->homeTeam);

        $this->postJson($this->url(), $this->hccBody($coach))->assertCreated();
        $this->postJson($this->url(), $this->hccBody($coach, ['minute' => 8]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'hcc_limit_reached');
    }

    public function test_hcc_moze_samo_glavni_trener_te_ekipe(): void
    {
        $assistant = $this->seedCoach($this->homeTeam, 'Pomocni');
        $awayHead = $this->seedCoach($this->awayTeam);

        $this->postJson($this->url(), $this->hccBody($assistant))->assertJsonValidationErrors('coach_id');
        $this->postJson($this->url(), $this->hccBody($awayHead))->assertJsonValidationErrors('coach_id');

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

    //------------------------------------ faulovi igrača

    private function seedFouls(int $player, int $team, int $quarter, int $count, string $tip): void
    {
        for ($i = 0; $i < $count; $i++) {
            DB::table('aktivnost')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'redni_broj' => (int) DB::table('aktivnost')->where('id_utakmica', $this->match)->max('redni_broj') + 1,
                'id_utakmica' => $this->match,
                'tip' => $tip,
                'id_igrac' => $player,
                'id_selekcija' => $team,
                'cetvrtina' => $quarter,
                'kreirano' => now(),
                'ponisten' => false,
            ]);
        }
    }

    public static function vrsteFaulova(): array
    {
        return [
            'osobni' => ['foul_personal', 'Osobna_P', 'P'],
            'tehnicki' => ['foul_technical', 'Tehnicka_T', 'T'],
            'nesportski' => ['foul_unsportsmanlike', 'Nesportska_U', 'U'],
            'diskvalificirajuci' => ['foul_disqualifying', 'Diskvalifikacijska_D', 'D'],
        ];
    }
 
    private function igrac(\Illuminate\Testing\TestResponse $response, int $id): array
    {
        return collect($response->json('state.home.players'))->firstWhere('player_id', $id);
    }

    #[DataProvider('vrsteFaulova')]
    public function test_zapisuje_faul_i_vraca_stanje(string $type, string $tip, string $oznaka): void
    {
        $body = $this->body(['type' => $type]);
 
        $response = $this->postJson($this->url(), $body)
            ->assertCreated()
            ->assertJsonPath('data.id', $body['id'])
            ->assertJsonPath('data.type', $type)
            ->assertJsonPath('data.team', 'home')
            ->assertJsonPath('data.player_id', $this->home[0])
            ->assertJsonPath('data.minute', null)
            ->assertJsonPath('state.home.team_fouls_current_quarter', 1);
 
        $player = $this->igrac($response, $this->home[0]);
        $this->assertSame(1, $player['foul_count']);
        $this->assertSame($oznaka, $player['fouls'][0]['type']);
        // samo D isključuje već prvim faulom
        if($oznaka === 'D'){
            $this->assertSame(true, $player['is_disqualified']);
        }else{
            $this->assertSame(false, $player['is_disqualified']);
        }
        
        $this->assertDatabaseHas('aktivnost', [
            'id' => $body['id'], 'id_utakmica' => $this->match, 'tip' => $tip, 'id_igrac' => $this->home[0],
            'id_selekcija' => $this->homeTeam, 'cetvrtina' => 1, 'ponisten' => 0,
        ]);
    }
 
    #[DataProvider('vrsteFaulova')]
    public function test_ponovljeni_faul_ne_stvara_duplikat(string $type): void
    {
        $body = $this->body(['type' => $type]);
 
        $this->postJson($this->url(), $body)->assertCreated();
        $this->postJson($this->url(), $body)
            ->assertOk()
            ->assertJsonPath('data.id', $body['id']);
 
        $this->assertDatabaseCount('aktivnost', 1);
    }
 
    #[DataProvider('vrsteFaulova')]
    public function test_isti_id_faula_s_drugim_podacima_je_konflikt(string $type): void
    {
        $body = $this->body(['type' => $type]);
        $this->postJson($this->url(), $body)->assertCreated();
 
        $this->postJson($this->url(), array_merge($body, ['player_id' => $this->home[1]]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'event_id_conflict');
 
        $this->assertDatabaseCount('aktivnost', 1);
    }
 
    #[DataProvider('vrsteFaulova')]
    public function test_faul_zahtijeva_igraca_i_ne_prima_minutu(string $type): void
    {
        $bezIgraca = $this->body(['type' => $type]);
        unset($bezIgraca['player_id']);
 
        $this->postJson($this->url(), $bezIgraca)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('player_id');
 
        $this->postJson($this->url(), $this->body(['type' => $type, 'minute' => 3]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('minute');
 
        $this->assertDatabaseCount('aktivnost', 0);
    }
 
    #[DataProvider('vrsteFaulova')]
    public function test_faulovi_ekipe_se_broje_po_cetvrtini(string $type, string $tip): void
    {
        $this->seedFouls($this->home[1], $this->homeTeam, 1, 1, $tip);
        $this->startQuarter(2);
 
        $this->postJson($this->url(), $this->body(['type' => $type, 'quarter' => 2]))
            ->assertCreated()
            ->assertJsonPath('state.home.team_fouls_current_quarter', 1);
    }
 
    #[DataProvider('vrsteFaulova')]
    public function test_igrac_s_klupe_ne_moze_napraviti_faul(string $type): void
    {
        $this->postJson($this->url(), $this->body(['type' => $type, 'player_id' => $this->home[5]]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'player_not_on_court');
 
        $this->assertDatabaseCount('aktivnost', 0);
    }
 
    // ------------------------------------------------------------ isključenje
 
    // [tip ranijih faulova u bazi, koliko ih seedati, novi faul, isključen?]
    public static function slucajeviIskljucenja(): array
    {
        return [
            '4 osobna' => ['Osobna_P', 3, 'foul_personal', false],
            '5 osobnih' => ['Osobna_P', 4, 'foul_personal', true],
            '1 tehnicki' => ['Tehnicka_T', 0, 'foul_technical', false],
            '1 nesportski' => ['Nesportska_U', 0, 'foul_unsportsmanlike', false],
            '2 tehnicka' => ['Tehnicka_T', 1, 'foul_technical', true],
            '2 nesportska' => ['Nesportska_U', 1, 'foul_unsportsmanlike', true],
            'tehnicki i nesportski' => ['Tehnicka_T', 1, 'foul_unsportsmanlike', true],
            'diskvalificirajuci' => ['Osobna_P', 0, 'foul_disqualifying', true],
            '3 osobna i 1 tehnicki' => ['Osobna_P', 3, 'foul_technical', false],
            '3 osobna i 1 nesportski' => ['Osobna_P', 3, 'foul_unsportsmanlike', false],
            '4 osobna i 1 tehnicki' => ['Osobna_P', 4, 'foul_technical', true],
            '4 osobna i 1 nesportski' => ['Osobna_P', 4, 'foul_unsportsmanlike', true]
        ];
    }
 
    #[DataProvider('slucajeviIskljucenja')]
    public function test_iskljucenje_igraca(string $raniji, int $koliko, string $type, bool $iskljucen): void
    {
        $this->seedFouls($this->home[0], $this->homeTeam, 1, $koliko, $raniji);
 
        $response = $this->postJson($this->url(), $this->body(['type' => $type]))
            ->assertCreated()
            ->assertJsonPath('state.home.team_fouls_current_quarter', $koliko + 1);
 
        $player = $this->igrac($response, $this->home[0]);
        $this->assertSame($koliko + 1, $player['foul_count']);
        $this->assertSame($iskljucen, $player['is_disqualified']);
        $this->assertSame(! $iskljucen, $player['on_court']);
 
        if ($iskljucen) {
            // isključeni igrač više ne može dobiti faul
            $this->postJson($this->url(), $this->body(['type' => $type]))
                ->assertStatus(409)
                ->assertJsonPath('code', 'player_disqualified');
        }
    }

    //------------------------------------faulovi trenera

    // $team je 'home' / 'away' ili id selekcije
    private function seedCoach(int|string $team = 'home', string $uloga = 'Glavni'): int
    {
        $side = is_int($team) ? ($team === $this->awayTeam ? 'away' : 'home') : $team;
        $team = $side === 'home' ? $this->homeTeam : $this->awayTeam;
 
        $id = DB::table('trener')->insertGetId([
            'ime' => 'Trener',
            'prezime' => "$side-$uloga",
            'broj_licence' => "T-$side-$uloga",
            'id_klub' => DB::table('selekcija')->where('id', $team)->value('id_klub'),
        ]);
 
        DB::table('utakmica_trener')->insert([
            'id_utakmica' => $this->match, 'id_trener' => $id, 'id_selekcija' => $team, 'uloga' => $uloga,
        ]);
 
        return $id;
    }
 
    private function coachBody(string $type, int $coach, array $over = []): array
    {
        return array_merge([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => $type,
            'team' => 'home',
            'coach_id' => $coach,
            'quarter' => 1,
        ], $over);
    }
 
    // zapisuje ranije faulove trenera domaćina izravno u bazu
    private function seedCoachFouls(int $coach, int $quarter, array $tipovi): void
    {
        foreach ($tipovi as $tip) {
            DB::table('aktivnost')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'redni_broj' => (int) DB::table('aktivnost')->where('id_utakmica', $this->match)->max('redni_broj') + 1,
                'id_utakmica' => $this->match,
                'tip' => $tip,
                'id_trener' => $coach,
                'id_selekcija' => $this->homeTeam,
                'cetvrtina' => $quarter,
                'kreirano' => now(),
                'ponisten' => false,
            ]);
        }
    }
 
    private function trener(\Illuminate\Testing\TestResponse $response, int $id): array
    {
        return collect($response->json('state.home.coaches'))->firstWhere('coach_id', $id);
    }
 
    public static function vrsteFaulovaTrenera(): array
    {
        return [
            'tehnicki trenera (C)' => ['foul_coach_technical', 'Tehnicka_C', 'C'],
            'tehnicki klupe (B)' => ['foul_bench_technical', 'Tehnicka_B', 'B'],
            'diskvalificirajuci (D)' => ['foul_disqualifying', 'Diskvalifikacijska_D', 'D'],
        ];
    }
 
    // ------------------------------------------------------------ zapis
 
    #[DataProvider('vrsteFaulovaTrenera')]
    public function test_zapisuje_faul_trenera_i_vraca_stanje(string $type, string $tip, string $oznaka): void
    {
        $coach = $this->seedCoach();
        $body = $this->coachBody($type, $coach);
 
        $response = $this->postJson($this->url(), $body)
            ->assertCreated()
            ->assertJsonPath('data.id', $body['id'])
            ->assertJsonPath('data.sequence', 1)
            ->assertJsonPath('data.type', $type)
            ->assertJsonPath('data.team', 'home')
            ->assertJsonPath('data.coach_id', $coach)
            ->assertJsonPath('data.player_id', null)
            ->assertJsonPath('data.minute', null)
            ->assertJsonPath('state.home.team_fouls_current_quarter', 0);
 
        $trener = $this->trener($response, $coach);
        $this->assertCount(1, $trener['fouls']);
        $this->assertSame($oznaka, $trener['fouls'][0]['type']);
        $this->assertSame($oznaka === 'D', $trener['is_disqualified']);
 
        $this->assertDatabaseHas('aktivnost', [
            'id' => $body['id'], 'id_utakmica' => $this->match, 'tip' => $tip, 'id_trener' => $coach,
            'id_igrac' => null, 'id_selekcija' => $this->homeTeam, 'cetvrtina' => 1, 'ponisten' => 0,
        ]);
    }
 
    #[DataProvider('vrsteFaulovaTrenera')]
    public function test_ponovljeni_faul_trenera_ne_stvara_duplikat(string $type): void
    {
        $body = $this->coachBody($type, $this->seedCoach());
 
        $this->postJson($this->url(), $body)->assertCreated();
        $this->postJson($this->url(), $body)
            ->assertOk()
            ->assertJsonPath('data.id', $body['id']);
 
        $this->assertDatabaseCount('aktivnost', 1);
    }
 
    #[DataProvider('vrsteFaulovaTrenera')]
    public function test_isti_id_faula_trenera_s_drugim_podacima_je_konflikt(string $type): void
    {
        $body = $this->coachBody($type, $this->seedCoach());
        $gost = $this->seedCoach('away');
        $this->postJson($this->url(), $body)->assertCreated();
 
        $this->postJson($this->url(), array_merge($body, ['team' => 'away', 'coach_id' => $gost]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'event_id_conflict');
 
        $this->assertDatabaseCount('aktivnost', 1);
    }
 
    // ------------------------------------------------------------ validacija
 
    #[DataProvider('vrsteFaulovaTrenera')]
    public function test_faul_trenera_zahtijeva_trenera_i_ne_prima_minutu(string $type): void
    {
        $coach = $this->seedCoach();
 
        $bezTrenera = $this->coachBody($type, $coach);
        unset($bezTrenera['coach_id']);
 
        $this->postJson($this->url(), $bezTrenera)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('coach_id');
 
        $this->postJson($this->url(), $this->coachBody($type, $coach, ['minute' => 3]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('minute');
 
        $this->assertDatabaseCount('aktivnost', 0);
    }

    #[DataProvider('vrsteFaulovaTrenera')]
    public function test_faul_trenera_s_nepotpunim_podacima_se_odbija(string $type): void
    {
        $coach = $this->seedCoach();
 
        // coach_id je pokriven testom iznad
        foreach (['id', 'type', 'team', 'quarter'] as $polje) {
            $body = $this->coachBody($type, $coach);
            unset($body[$polje]);
 
            $this->postJson($this->url(), $body)
                ->assertUnprocessable()
                ->assertJsonValidationErrors($polje);
        }
 
        $this->assertDatabaseCount('aktivnost', 0);
    }
 
    // za D to znači da se ne smiju poslati i igrač i trener
    // (B prima igrača s klupe, to pokrivaju testovi isključenja klupe niže)
    #[DataProvider('vrsteFaulovaTrenera')]
    public function test_faul_trenera_ne_prima_i_igraca(string $type): void
    {
        $body = $this->coachBody($type, $this->seedCoach(), ['player_id' => $this->home[0]]);
 
        $response = $this->postJson($this->url(), $body);

        if ($type === 'foul_bench_technical') {
            // igrač je na terenu, pa se faul upisuje njemu, a ne klupi
            $response->assertStatus(409)->assertJsonPath('code', 'player_on_court');
        } else {
            $response->assertUnprocessable()
                ->assertJsonValidationErrors($type === 'foul_disqualifying' ? 'coach_id' : 'player_id');
        }
 
        $this->assertDatabaseCount('aktivnost', 0);
    }
 
    // ------------------------------------------------------------ pravila igre
 
    #[DataProvider('vrsteFaulovaTrenera')]
    public function test_faul_se_ne_upisuje_pomocnom_treneru(string $type): void
    {
        $pomocni = $this->seedCoach('home', 'Pomocni');
 
        $this->postJson($this->url(), $this->coachBody($type, $pomocni))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('coach_id');
 
        $this->assertDatabaseCount('aktivnost', 0);
    }
 
    #[DataProvider('vrsteFaulovaTrenera')]
    public function test_trener_mora_biti_upisan_za_tu_ekipu(string $type): void
    {
        $gost = $this->seedCoach('away');
 
        $this->postJson($this->url(), $this->coachBody($type, $gost))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('coach_id');
 
        $this->assertDatabaseCount('aktivnost', 0);
    }
 
    // ------------------------------------------------------------ četvrtine
 
    // Faulovi trenera NISU ekipni faulovi, a zbrajaju se kroz cijelu utakmicu.
    #[DataProvider('vrsteFaulovaTrenera')]
    public function test_faul_trenera_nije_ekipni_faul_i_ne_brise_se_po_cetvrtini(string $type): void
    {
        $coach = $this->seedCoach();
        $this->seedCoachFouls($coach, 1, ['Tehnicka_B']);
        $this->startQuarter(2);
        $this->seedFouls($this->home[1], $this->homeTeam, 2, 1, 'Osobna_P');
 
        $response = $this->postJson($this->url(), $this->coachBody($type, $coach, ['quarter' => 2]))
            ->assertCreated()
            // samo faul igrača
            ->assertJsonPath('state.home.team_fouls_current_quarter', 1);
 
        $trener = $this->trener($response, $coach);
        $this->assertSame([1, 2], array_column($trener['fouls'], 'quarter'));
    }
 
    public function test_dva_c_u_razlicitim_cetvrtinama_iskljucuju_trenera(): void
    {
        $coach = $this->seedCoach();
        $this->seedCoachFouls($coach, 1, ['Tehnicka_C']);
        $this->startQuarter(2);
 
        $response = $this->postJson($this->url(), $this->coachBody('foul_coach_technical', $coach, ['quarter' => 2]))
            ->assertCreated();
 
        $this->assertTrue($this->trener($response, $coach)['is_disqualified']);
    }
 
    // ------------------------------------------------------------ isključenje
 
    // [raniji faulovi u bazi, novi faul, isključen?]
    public static function slucajeviIskljucenjaTrenera(): array
    {
        return [
            '1 C' => [[], 'foul_coach_technical', false],
            '1 B' => [[], 'foul_bench_technical', false],
            '2 C' => [['Tehnicka_C'], 'foul_coach_technical', true],
            '2 B' => [['Tehnicka_B'], 'foul_bench_technical', false],
            'B pa C' => [['Tehnicka_B'], 'foul_coach_technical', false],
            'C pa B' => [['Tehnicka_C'], 'foul_bench_technical', false],
            '3 B' => [['Tehnicka_B', 'Tehnicka_B'], 'foul_bench_technical', true],
            '2 B pa C' => [['Tehnicka_B', 'Tehnicka_B'], 'foul_coach_technical', true],
            'C i B pa B' => [['Tehnicka_C', 'Tehnicka_B'], 'foul_bench_technical', true],
            'diskvalificirajuci' => [[], 'foul_disqualifying', true],
        ];
    }
 
    #[DataProvider('slucajeviIskljucenjaTrenera')]
    public function test_iskljucenje_trenera(array $raniji, string $type, bool $iskljucen): void
    {
        $coach = $this->seedCoach();
        $this->seedCoachFouls($coach, 1, $raniji);
 
        $response = $this->postJson($this->url(), $this->coachBody($type, $coach))
            ->assertCreated();
 
        $trener = $this->trener($response, $coach);
        $this->assertCount(count($raniji) + 1, $trener['fouls']);
        $this->assertSame($iskljucen, $trener['is_disqualified']);
 
        if ($iskljucen) {
            // isključeni trener više ne može dobiti nijedan faul
            foreach (self::vrsteFaulovaTrenera() as [$novi]) {
                $this->postJson($this->url(), $this->coachBody($novi, $coach))
                    ->assertStatus(409)
                    ->assertJsonPath('code', 'coach_disqualified');
            }
        }
    }
 
    // ------------------------------------------------------------ isključenje osobe s klupe

    private function benchBody(int $head, array $over = []): array
    {
        return $this->coachBody('foul_bench_technical', $head, $over);
    }

    private function igracKlupe(\Illuminate\Testing\TestResponse $response, int $id): array
    {
        return $this->igrac($response, $id);
    }

    public function test_diskvalifikacija_igraca_s_klupe_je_b_treneru_a_igrac_je_iskljucen(): void
    {
        $head = $this->seedCoach();
        $body = $this->benchBody($head, ['player_id' => $this->home[5]]);

        $response = $this->postJson($this->url(), $body)
            ->assertCreated()
            ->assertJsonPath('data.type', 'foul_bench_technical')
            ->assertJsonPath('data.coach_id', $head)
            ->assertJsonPath('data.player_id', $this->home[5])
            ->assertJsonPath('data.assistant_coach_id', null)
            ->assertJsonPath('state.home.team_fouls_current_quarter', 0);

        // faul je B glavnom treneru, a ne u kućici igrača
        $trener = $this->trener($response, $head);
        $this->assertSame(['B'], array_column($trener['fouls'], 'type'));
        $this->assertFalse($trener['is_disqualified']);

        $igrac = $this->igracKlupe($response, $this->home[5]);
        $this->assertTrue($igrac['is_disqualified']);
        $this->assertFalse($igrac['on_court']);
        $this->assertSame([], $igrac['fouls']);

        $this->assertDatabaseHas('aktivnost', [
            'id' => $body['id'], 'tip' => 'Tehnicka_B', 'id_trener' => $head, 'id_igrac' => $this->home[5],
        ]);
    }

    public function test_iskljuceni_igrac_s_klupe_ne_moze_ponovno_dobiti_faul_ni_uci(): void
    {
        $head = $this->seedCoach();
        $this->postJson($this->url(), $this->benchBody($head, ['player_id' => $this->home[5]]))->assertCreated();

        $this->postJson($this->url(), $this->benchBody($head, ['player_id' => $this->home[5]]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'player_disqualified');

        $this->postJson($this->url(), $this->subBody())
            ->assertStatus(409)
            ->assertJsonPath('code', 'player_disqualified');

        $this->assertDatabaseCount('aktivnost', 1);
    }

    public function test_diskvalifikacija_pomocnog_trenera_je_b_glavnom_a_pomocni_je_iskljucen(): void
    {
        $head = $this->seedCoach();
        $assistant = $this->seedCoach('home', 'Pomocni');
        $body = $this->benchBody($head, ['assistant_coach_id' => $assistant]);

        $response = $this->postJson($this->url(), $body)
            ->assertCreated()
            ->assertJsonPath('data.coach_id', $head)
            ->assertJsonPath('data.assistant_coach_id', $assistant)
            ->assertJsonPath('data.player_id', null);

        $this->assertSame(['B'], array_column($this->trener($response, $head)['fouls'], 'type'));
        $this->assertFalse($this->trener($response, $head)['is_disqualified']);
        $this->assertTrue($this->trener($response, $assistant)['is_disqualified']);
        $this->assertSame([], $this->trener($response, $assistant)['fouls']);

        $this->postJson($this->url(), $this->benchBody($head, ['assistant_coach_id' => $assistant]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'coach_disqualified');

        $this->assertDatabaseHas('aktivnost', ['id' => $body['id'], 'id_pomocni_trener' => $assistant]);
    }

    public function test_tri_iskljucenja_klupe_iskljucuju_glavnog_trenera(): void
    {
        $head = $this->seedCoach();
        $assistant = $this->seedCoach('home', 'Pomocni');

        $this->postJson($this->url(), $this->benchBody($head, ['player_id' => $this->home[5]]))->assertCreated();
        $this->postJson($this->url(), $this->benchBody($head, ['assistant_coach_id' => $assistant]))->assertCreated();
        $response = $this->postJson($this->url(), $this->benchBody($head))->assertCreated();

        $this->assertTrue($this->trener($response, $head)['is_disqualified']);
    }

    public function test_osoba_s_klupe_mora_biti_ispravna(): void
    {
        $head = $this->seedCoach();
        $assistant = $this->seedCoach('home', 'Pomocni');
        $gost = $this->seedCoach('away', 'Pomocni');

        // igrač s terena: faul se upisuje igraču
        $this->postJson($this->url(), $this->benchBody($head, ['player_id' => $this->home[0]]))
            ->assertStatus(409)->assertJsonPath('code', 'player_on_court');
        // igrač druge ekipe
        $this->postJson($this->url(), $this->benchBody($head, ['player_id' => $this->away[5]]))
            ->assertUnprocessable()->assertJsonValidationErrors('player_id');
        // glavni trener nije pomoćni, a trener druge ekipe nije u ovoj ekipi
        $this->postJson($this->url(), $this->benchBody($head, ['assistant_coach_id' => $head]))
            ->assertUnprocessable()->assertJsonValidationErrors('assistant_coach_id');
        $this->postJson($this->url(), $this->benchBody($head, ['assistant_coach_id' => $gost]))
            ->assertUnprocessable()->assertJsonValidationErrors('assistant_coach_id');
        // ne mogu oba odjednom
        $this->postJson($this->url(), $this->benchBody($head, ['player_id' => $this->home[5], 'assistant_coach_id' => $assistant]))
            ->assertUnprocessable()->assertJsonValidationErrors('player_id');

        $this->assertDatabaseCount('aktivnost', 0);
    }

    public function test_osoba_s_klupe_ne_moze_se_poslati_uz_ostale_faulove_trenera(): void
    {
        $head = $this->seedCoach();
        $assistant = $this->seedCoach('home', 'Pomocni');

        foreach (['foul_coach_technical', 'foul_disqualifying'] as $type) {
            $this->postJson($this->url(), $this->coachBody($type, $head, ['assistant_coach_id' => $assistant]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('assistant_coach_id');
        }

        $this->assertDatabaseCount('aktivnost', 0);
    }

    public function test_ponovljeno_iskljucenje_klupe_ne_stvara_duplikat_a_drugi_igrac_je_konflikt(): void
    {
        $head = $this->seedCoach();
        $body = $this->benchBody($head, ['player_id' => $this->home[5]]);

        $this->postJson($this->url(), $body)->assertCreated();
        $this->postJson($this->url(), $body)->assertOk()->assertJsonPath('data.id', $body['id']);
        $this->postJson($this->url(), array_merge($body, ['player_id' => $this->home[4]]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'event_id_conflict');

        $this->assertDatabaseCount('aktivnost', 1);
    }

    public function test_undo_iskljucenja_klupe_vraca_osobu(): void
    {
        $head = $this->seedCoach();
        $assistant = $this->seedCoach('home', 'Pomocni');
        [$igracId, $pomocniId] = $this->postEvents(
            $this->benchBody($head, ['player_id' => $this->home[5]]),
            $this->benchBody($head, ['assistant_coach_id' => $assistant])
        );

        $response = $this->postJson($this->undoUrl($pomocniId))->assertOk();
        $this->assertFalse($this->trener($response, $assistant)['is_disqualified']);
        $this->assertCount(1, $this->trener($response, $head)['fouls']);

        $response = $this->postJson($this->undoUrl($igracId))->assertOk();
        $this->assertFalse($this->igracKlupe($response, $this->home[5])['is_disqualified']);
        $this->assertSame([], $this->trener($response, $head)['fouls']);
    }

    //------------------------------------kraj četvrtine

    private function quarterEndBody(array $over = []): array
    {
        return array_merge([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => 'quarter_end',
            'quarter' => 1,
        ], $over);
    }

    public function test_zapisuje_kraj_cetvrtine_i_zatvara_cetvrtinu(): void
    {
        $body = $this->quarterEndBody();

        $this->postJson($this->url(), $body)
            ->assertCreated()
            ->assertJsonPath('data.id', $body['id'])
            ->assertJsonPath('data.type', 'quarter_end')
            ->assertJsonPath('data.team', null)
            ->assertJsonPath('data.player_id', null)
            ->assertJsonPath('data.minute', null)
            ->assertJsonPath('state.current_quarter', 1)
            ->assertJsonPath('state.quarter_open', false);

        $this->assertDatabaseHas('aktivnost', [
            'id_utakmica' => $this->match, 'tip' => 'Zavrsi_cetvrtinu', 'id_selekcija' => null, 'cetvrtina' => 1, 'ponisten' => 0,
        ]);
    }

    public function test_ponovljeni_kraj_cetvrtine_ne_stvara_duplikat(): void
    {
        $body = $this->quarterEndBody();

        $this->postJson($this->url(), $body)->assertCreated();
        $this->postJson($this->url(), $body)
            ->assertOk()
            ->assertJsonPath('data.id', $body['id']);

        $this->assertDatabaseCount('aktivnost', 1);
    }

    public function test_kraj_cetvrtine_ne_prima_ekipu_igraca_ni_minutu(): void
    {
        $this->postJson($this->url(), $this->quarterEndBody(['team' => 'home']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('team');

        $this->postJson($this->url(), $this->quarterEndBody(['player_id' => $this->home[0]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('player_id');

        $this->postJson($this->url(), $this->quarterEndBody(['minute' => 5]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('minute');

        $this->assertDatabaseCount('aktivnost', 0);
    }

    public function test_kraj_cetvrtine_se_ne_moze_upisati_dvaput(): void
    {
        $this->postJson($this->url(), $this->quarterEndBody())->assertCreated();

        $this->postJson($this->url(), $this->quarterEndBody())
            ->assertStatus(409)
            ->assertJsonPath('code', 'quarter_closed');

        $this->assertDatabaseCount('aktivnost', 1);
    }

    public function test_stanje_oznacava_zavrsene_cetvrtine(): void
    {
        $this->postJson($this->url(), $this->body(['type' => 'score_2']))->assertCreated()
            ->assertJsonPath('state.score_by_quarter.0.is_finished', false);

        $this->postJson($this->url(), $this->quarterEndBody())->assertCreated()
            ->assertJsonPath('state.score_by_quarter.0.is_finished', true);
    }

    public function test_prazna_cetvrtina_se_ne_moze_zavrsiti_s_jasnom_porukom(): void
    {
        $this->postJson($this->url(), $this->quarterEndBody())->assertCreated();

        $this->postJson($this->url(), $this->quarterEndBody(['quarter' => 2]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'quarter_closed')
            ->assertJsonPath('message', 'Četvrtina 2 nema nijedan događaj. Upišite barem jedan događaj prije završetka četvrtine.');

        $this->assertDatabaseCount('aktivnost', 1);
    }

    public function test_kraj_cetvrtine_mora_biti_u_trenutnoj_cetvrtini(): void
    {
        $this->postJson($this->url(), $this->quarterEndBody(['quarter' => 2]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quarter');
    }

    public function test_prvi_dogadaj_sljedece_cetvrtine_otvara_je(): void
    {
        $this->postJson($this->url(), $this->quarterEndBody())->assertCreated();

        $this->postJson($this->url(), $this->body(['quarter' => 2]))
            ->assertCreated()
            ->assertJsonPath('data.quarter', 2)
            ->assertJsonPath('state.current_quarter', 2)
            ->assertJsonPath('state.quarter_open', true)
            ->assertJsonPath('state.score_by_quarter.1.quarter', 2);

        // četvrtina 1 je i dalje zatvorena za nove događaje
        $this->postJson($this->url(), $this->body(['quarter' => 1]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quarter');
    }

    public function test_ne_moze_se_preskociti_cetvrtina(): void
    {
        $this->postJson($this->url(), $this->quarterEndBody())->assertCreated();

        $this->postJson($this->url(), $this->body(['quarter' => 3]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quarter');
    }

    public function test_ekipni_faulovi_se_resetiraju_nakon_kraja_cetvrtine(): void
    {
        $this->seedFouls($this->home[0], $this->homeTeam, 1, 3, 'Osobna_P');

        $this->postJson($this->url(), $this->quarterEndBody())
            ->assertCreated()
            ->assertJsonPath('state.home.team_fouls_current_quarter', 0);

        // faulovi igrača ostaju zapisani u četvrtini u kojoj su napravljeni
        $this->postJson($this->url(), $this->body(['type' => 'foul_personal', 'quarter' => 2]))
            ->assertCreated()
            ->assertJsonPath('state.home.team_fouls_current_quarter', 1);
    }

    public function test_timeouti_novog_poluvremena_dostupni_su_odmah_nakon_kraja_cetvrtine(): void
    {
        $this->startQuarter(2);
        foreach ([3, 6] as $minute) {
            $this->postJson($this->url(), $this->timeoutBody(['quarter' => 2, 'minute' => $minute]))->assertCreated();
        }

        $this->postJson($this->url(), $this->quarterEndBody(['quarter' => 2]))
            ->assertCreated()
            ->assertJsonPath('state.home.timeouts_remaining', 3);

        $this->postJson($this->url(), $this->timeoutBody(['quarter' => 3, 'minute' => 1]))
            ->assertCreated()
            ->assertJsonPath('state.home.timeouts_remaining', 2);
    }

    public function test_nakon_cetvrte_cetvrtine_neizjednaceno_utakmica_se_mora_zavrsiti(): void
    {
        $this->startQuarter(4);

        $this->postJson($this->url(), $this->quarterEndBody(['quarter' => 4]))
            ->assertCreated()
            ->assertJsonPath('state.can_finish', true);

        $this->postJson($this->url(), $this->body(['quarter' => 5]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'match_must_finish');

        $this->assertDatabaseCount('aktivnost', 2);
    }

    public function test_nakon_cetvrte_cetvrtine_izjednaceno_pocinje_produzetak(): void
    {
        $this->startQuarter(4); // domaćin vodi 2:0
        $this->postJson($this->url(), $this->body(['quarter' => 4, 'team' => 'away', 'player_id' => $this->away[0]]))
            ->assertCreated();

        $this->postJson($this->url(), $this->quarterEndBody(['quarter' => 4]))
            ->assertCreated()
            ->assertJsonPath('state.can_finish', false);

        $this->postJson($this->url(), $this->body(['quarter' => 5]))
            ->assertCreated()
            ->assertJsonPath('state.current_quarter', 5)
            ->assertJsonPath('state.is_overtime', true)
            ->assertJsonPath('state.quarter_open', true);
    }

    //------------------------------------poništavanje događaja (KOSH-126)

    private function undoUrl(string $eventId, ?int $match = null): string
    {
        return $this->url($match) . '/' . $eventId . '/undo';
    }

    // upisuje događaje preko API-ja i vraća njihove id-jeve
    private function postEvents(array ...$bodies): array
    {
        $ids = [];
        foreach ($bodies as $body) {
            $this->postJson($this->url(), $body)->assertCreated();
            $ids[] = $body['id'];
        }

        return $ids;
    }

    public function test_ponistava_zadnji_dogadaj_i_preracunava_stanje(): void
    {
        [$prvi, $drugi] = $this->postEvents(
            $this->body(['type' => 'score_2']),
            $this->body(['type' => 'score_3'])
        );

        $this->postJson($this->undoUrl($drugi))
            ->assertOk()
            ->assertJsonPath('data.id', $drugi)
            ->assertJsonPath('data.is_undone', true)
            ->assertJsonPath('data.undone_by', $this->scorer)
            ->assertJsonPath('state.score.home', 2)
            ->assertJsonPath('state.last_sequence', 1);

        $this->assertNotNull($this->postJson($this->undoUrl($drugi))->json('data.undone_at'));
        $this->assertDatabaseHas('aktivnost', ['id' => $prvi, 'ponisten' => 0]);
    }

    public function test_ponisteni_dogadaj_ostaje_u_bazi_s_tragom(): void
    {
        [$id] = $this->postEvents($this->body());

        $this->postJson($this->undoUrl($id))->assertOk();

        $this->assertDatabaseHas('aktivnost', [
            'id' => $id, 'ponisten' => 1, 'ponistio_korisnik' => $this->scorer,
        ]);
        $this->assertNotNull(DB::table('aktivnost')->where('id', $id)->value('ponisten_u'));
        $this->assertDatabaseCount('aktivnost', 1);
    }

    public function test_ponovljeni_undo_ne_ponistava_sljedeci_dogadaj(): void
    {
        [$prvi, $drugi] = $this->postEvents($this->body(), $this->body());

        $this->postJson($this->undoUrl($drugi))->assertOk();
        $this->postJson($this->undoUrl($drugi))
            ->assertOk()
            ->assertJsonPath('data.is_undone', true)
            ->assertJsonPath('state.score.home', 2);

        $this->assertDatabaseHas('aktivnost', ['id' => $prvi, 'ponisten' => 0]);
    }

    public function test_ne_moze_se_ponistiti_dogadaj_koji_nije_zadnji(): void
    {
        [$prvi] = $this->postEvents($this->body(), $this->body());

        $this->postJson($this->undoUrl($prvi))
            ->assertStatus(409)
            ->assertJsonPath('code', 'not_last_event');

        $this->assertDatabaseCount('aktivnost', 2);
        $this->assertDatabaseMissing('aktivnost', ['ponisten' => 1]);
    }

    public function test_nakon_undo_moze_se_ponistiti_prethodni_dogadaj(): void
    {
        [$prvi, $drugi] = $this->postEvents($this->body(), $this->body());

        $this->postJson($this->undoUrl($drugi))->assertOk();
        $this->postJson($this->undoUrl($prvi))
            ->assertOk()
            ->assertJsonPath('state.score.home', 0)
            ->assertJsonPath('state.last_sequence', 0);
    }

    public function test_novi_dogadaj_nakon_undo_dobiva_novi_redni_broj(): void
    {
        [$id] = $this->postEvents($this->body());
        $this->postJson($this->undoUrl($id))->assertOk();

        $this->postJson($this->url(), $this->body())
            ->assertCreated()
            ->assertJsonPath('data.sequence', 2)
            ->assertJsonPath('state.score.home', 2);
    }

    public function test_nepoznat_dogadaj_i_dogadaj_druge_utakmice_nisu_pronadeni(): void
    {
        $this->postJson($this->undoUrl((string) \Illuminate\Support\Str::uuid()))
            ->assertNotFound()
            ->assertJsonPath('code', 'event_not_found');

        $drugaUtakmica = DB::table('utakmica')->insertGetId([
            'broj_utakmice' => 2, 'id_izdanje_lige' => DB::table('utakmica')->value('id_izdanje_lige'),
            'id_selekcija_domacin' => $this->homeTeam, 'id_selekcija_gost' => $this->awayTeam,
            'datum_vrijeme' => '2026-12-21 18:00:00', 'id_zapisnicar' => $this->scorer, 'status' => 'U_tijeku',
        ]);
        [$id] = $this->postEvents($this->body());

        $this->postJson($this->undoUrl($id, $drugaUtakmica))
            ->assertNotFound()
            ->assertJsonPath('code', 'event_not_found');

        $this->assertDatabaseHas('aktivnost', ['id' => $id, 'ponisten' => 0]);
    }

    public function test_undo_zahtijeva_utakmicu_u_tijeku(): void
    {
        [$id] = $this->postEvents($this->body());
        DB::table('utakmica')->where('id', $this->match)->update(['status' => 'Zavrsena']);

        $this->postJson($this->undoUrl($id))
            ->assertStatus(409)
            ->assertJsonPath('code', 'match_not_in_progress');

        $this->assertDatabaseHas('aktivnost', ['id' => $id, 'ponisten' => 0]);
    }

    public function test_undo_nepoznata_utakmica_je_404(): void
    {
        $this->postJson($this->undoUrl((string) \Illuminate\Support\Str::uuid(), 999999))
            ->assertNotFound()
            ->assertJsonPath('code', 'not_found');
    }

    public function test_undo_ne_moze_drugi_zapisnicar(): void
    {
        [$id] = $this->postEvents($this->body());

        $drugi = DB::table('korisnik')->insertGetId([
            'id_savez' => DB::table('savez')->value('id'), 'korisnicko_ime' => 'drugi', 'lozinka_hash' => 'x', 'uloga' => 'Zapisnicar',
        ]);
        Sanctum::actingAs(Korisnik::find($drugi));

        $this->postJson($this->undoUrl($id))
            ->assertForbidden()
            ->assertJsonPath('code', 'forbidden');

        $this->assertDatabaseHas('aktivnost', ['id' => $id, 'ponisten' => 0]);
    }

    public function test_undo_faula_vraca_faulove_igraca_i_ekipe(): void
    {
        [$id] = $this->postEvents($this->body(['type' => 'foul_personal']));

        $this->postJson($this->undoUrl($id))
            ->assertOk()
            ->assertJsonPath('state.home.team_fouls_current_quarter', 0)
            ->assertJsonPath('state.home.players.0.fouls', []);
    }

    public function test_undo_timeouta_vraca_timeout_ekipi(): void
    {
        [$id] = $this->postEvents($this->timeoutBody());

        $this->postJson($this->undoUrl($id))
            ->assertOk()
            ->assertJsonPath('state.home.timeouts_remaining', 2);
    }

    public function test_undo_zamjene_vraca_igraca_na_klupu(): void
    {
        [$id] = $this->postEvents([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => 'substitution', 'team' => 'home', 'quarter' => 1,
            'player_id' => $this->home[5], 'player_out_id' => $this->home[0],
        ]);

        $this->postJson($this->undoUrl($id))->assertOk();

        // igrač koji je izašao opet je na terenu, a onaj koji je ušao ne može zabilježiti koš
        $this->postJson($this->url(), $this->body(['player_id' => $this->home[0]]))->assertCreated();
        $this->postJson($this->url(), $this->body(['player_id' => $this->home[5]]))->assertStatus(409);
    }

    public function test_undo_kraja_cetvrtine_ponovno_otvara_cetvrtinu(): void
    {
        $this->postEvents($this->body());
        [$kraj] = $this->postEvents($this->quarterEndBody());

        $this->postJson($this->undoUrl($kraj))
            ->assertOk()
            ->assertJsonPath('state.quarter_open', true)
            ->assertJsonPath('state.current_quarter', 1);

        $this->postJson($this->url(), $this->body())->assertCreated();
    }

    public function test_undo_prvog_dogadaja_nove_cetvrtine_vraca_stanje_zavrsene_cetvrtine(): void
    {
        $this->postEvents($this->body(), $this->quarterEndBody());
        [$prviU2] = $this->postEvents($this->body(['quarter' => 2]));

        $this->postJson($this->undoUrl($prviU2))
            ->assertOk()
            ->assertJsonPath('state.current_quarter', 1)
            ->assertJsonPath('state.quarter_open', false);
    }

    public function test_kraj_cetvrtine_se_ne_moze_ponistiti_nakon_prvog_dogadaja_sljedece(): void
    {
        [, $kraj] = $this->postEvents($this->body(), $this->quarterEndBody());
        $this->postEvents($this->body(['quarter' => 2]));

        $this->postJson($this->undoUrl($kraj))
            ->assertStatus(409)
            ->assertJsonPath('code', 'not_last_event');
    }

    public function test_stanje_vraca_zadnji_neponisteni_dogadaj(): void
    {
        $this->getJson('/api/matches/' . $this->match . '/state')
            ->assertOk()
            ->assertJsonPath('data.last_event', null);

        [$prvi, $drugi] = $this->postEvents(
            $this->body(['type' => 'score_2']),
            $this->body(['type' => 'score_3', 'team' => 'away', 'player_id' => $this->away[0]])
        );

        $this->getJson('/api/matches/' . $this->match . '/state')
            ->assertJsonPath('data.last_event.id', $drugi)
            ->assertJsonPath('data.last_event.type', 'score_3')
            ->assertJsonPath('data.last_event.team', 'away')
            ->assertJsonPath('data.last_event.player_id', $this->away[0])
            ->assertJsonPath('data.last_event.quarter', 1);

        // nakon undo zadnji događaj je prethodni
        $this->postJson($this->undoUrl($drugi))
            ->assertOk()
            ->assertJsonPath('state.last_event.id', $prvi)
            ->assertJsonPath('state.last_event.type', 'score_2');
    }
}