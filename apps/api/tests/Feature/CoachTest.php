<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// KOSH-56 – treneri.
// Dok rute nisu zaštićene prijavom, Controller::federationId() vraća savez s id = 1.
// TODO login: dodati actingAs($admin) i testove 401 / 403.
class CoachTest extends TestCase
{
    use RefreshDatabase;

    private int $savez;
    private int $drugiSavez;
    private int $klub;
    private int $klubDrugogSaveza;

    protected function setUp(): void
    {
        parent::setUp();

        // id = 1 mora odgovarati savezu iz Controller::federationId()
        $this->savez      = DB::table('savez')->insertGetId(['id' => 1, 'naziv' => 'KS Varaždinske županije']);
        $this->drugiSavez = DB::table('savez')->insertGetId(['id' => 2, 'naziv' => 'KS Zagreb']);

        $this->klub             = DB::table('klub')->insertGetId(['naziv' => 'KK Varaždin', 'id_savez' => $this->savez]);
        $this->klubDrugogSaveza = DB::table('klub')->insertGetId(['naziv' => 'KK Zagreb', 'id_savez' => $this->drugiSavez]);
    }

    private function trener(string $ime, string $prezime, ?int $klub = null, string $licenca = 'HKS-T-1'): int
    {
        return DB::table('trener')->insertGetId([
            'ime' => $ime, 'prezime' => $prezime, 'broj_licence' => $licenca, 'id_klub' => $klub ?? $this->klub,
        ]);
    }

    private function unos(array $izmjene = []): array
    {
        return array_merge([
            'first_name'     => 'Ivan',
            'last_name'      => 'Kovačić',
            'license_number' => 'HKS-T-0193',
            'club_id'        => $this->klub,
        ], $izmjene);
    }

    // ---------------------------------------------------------------- POST

    public function test_kreira_trenera(): void
    {
        $this->postJson('/api/coaches', $this->unos())
            ->assertCreated()
            ->assertJsonStructure(['data' => ['id', 'first_name', 'last_name', 'license_number', 'club' => ['id', 'name']]])
            ->assertJsonPath('data.first_name', 'Ivan')
            ->assertJsonPath('data.last_name', 'Kovačić')
            ->assertJsonPath('data.license_number', 'HKS-T-0193')
            ->assertJsonPath('data.club.id', $this->klub)
            ->assertJsonPath('data.club.name', 'KK Varaždin');

        $this->assertDatabaseHas('trener', [
            'ime' => 'Ivan', 'prezime' => 'Kovačić', 'broj_licence' => 'HKS-T-0193', 'id_klub' => $this->klub,
        ]);
    }

    public function test_validacija_obaveznih_polja(): void
    {
        $this->postJson('/api/coaches', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['first_name', 'last_name', 'license_number', 'club_id']);
    }

    public function test_validacija_duljine_polja(): void
    {
        $this->postJson('/api/coaches', $this->unos(['first_name' => str_repeat('a', 101)]))->assertJsonValidationErrors('first_name');
        $this->postJson('/api/coaches', $this->unos(['last_name' => str_repeat('a', 101)]))->assertJsonValidationErrors('last_name');
        $this->postJson('/api/coaches', $this->unos(['license_number' => str_repeat('a', 51)]))->assertJsonValidationErrors('license_number');
    }

    public function test_klub_mora_postojati(): void
    {
        $this->postJson('/api/coaches', $this->unos(['club_id' => 9999]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('club_id');
    }

    public function test_klub_drugog_saveza_nije_dopusten(): void
    {
        $this->postJson('/api/coaches', $this->unos(['club_id' => $this->klubDrugogSaveza]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('club_id');

        $this->assertDatabaseCount('trener', 0);
    }

    // ---------------------------------------------------------------- GET popis

    public function test_popis_sortiran_po_prezimenu_samo_vlastiti_savez(): void
    {
        $this->trener('Ana', 'Zorić');
        $this->trener('Marko', 'Babić');
        $this->trener('Ivo', 'Babić');
        $this->trener('Tuđi', 'Trener', $this->klubDrugogSaveza);

        $this->getJson('/api/coaches')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.first_name', 'Ivo')
            ->assertJsonPath('data.1.first_name', 'Marko')
            ->assertJsonPath('data.2.last_name', 'Zorić')
            ->assertJsonPath('meta.total', 3);
    }

    public function test_filter_po_klubu(): void
    {
        $drugiKlub = DB::table('klub')->insertGetId(['naziv' => 'KK Ludbreg', 'id_savez' => $this->savez]);
        $this->trener('Ivan', 'Horvat');
        $this->trener('Petar', 'Perić', $drugiKlub);

        $this->getJson("/api/coaches?club_id=$drugiKlub")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.last_name', 'Perić');
    }

    public function test_pretraga_po_imenu_prezimenu_i_licenci(): void
    {
        $this->trener('Ivan', 'Horvat', null, 'VZ-T-1');
        $this->trener('Petar', 'Perić', null, 'VZ-T-2');

        $this->getJson('/api/coaches?search=horv')->assertJsonCount(1, 'data')->assertJsonPath('data.0.first_name', 'Ivan');
        $this->getJson('/api/coaches?search=Petar')->assertJsonCount(1, 'data')->assertJsonPath('data.0.last_name', 'Perić');
        $this->getJson('/api/coaches?search=T-2')->assertJsonCount(1, 'data')->assertJsonPath('data.0.last_name', 'Perić');
    }

    public function test_paginacija(): void
    {
        foreach (range(1, 3) as $i) {
            $this->trener("Ime$i", "Prezime$i");
        }

        $this->getJson('/api/coaches?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.page', 2)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);
    }

    // ---------------------------------------------------------------- GET jedan

    public function test_dohvat_jednog_trenera(): void
    {
        $id = $this->trener('Ivan', 'Horvat');

        $this->getJson("/api/coaches/$id")
            ->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.club.name', 'KK Varaždin');
    }

    public function test_nepostojeci_trener_vraca_404(): void
    {
        $this->getJson('/api/coaches/9999')
            ->assertNotFound()
            ->assertJsonPath('code', 'not_found');
    }

    public function test_trener_drugog_saveza_vraca_404(): void
    {
        $id = $this->trener('Tuđi', 'Trener', $this->klubDrugogSaveza);

        $this->getJson("/api/coaches/$id")->assertNotFound();
        $this->putJson("/api/coaches/$id", $this->unos())->assertNotFound();
        $this->deleteJson("/api/coaches/$id")->assertNotFound();
        $this->assertDatabaseHas('trener', ['id' => $id, 'ime' => 'Tuđi']);
    }

    // ---------------------------------------------------------------- PUT

    public function test_izmjena_trenera(): void
    {
        $id        = $this->trener('Ivan', 'Horvat');
        $drugiKlub = DB::table('klub')->insertGetId(['naziv' => 'KK Ludbreg', 'id_savez' => $this->savez]);

        $this->putJson("/api/coaches/$id", $this->unos(['last_name' => 'Novak', 'club_id' => $drugiKlub]))
            ->assertOk()
            ->assertJsonPath('data.last_name', 'Novak')
            ->assertJsonPath('data.club.name', 'KK Ludbreg');

        $this->assertDatabaseHas('trener', ['id' => $id, 'prezime' => 'Novak', 'id_klub' => $drugiKlub]);
    }

    public function test_izmjena_validira_podatke(): void
    {
        $id = $this->trener('Ivan', 'Horvat');

        $this->putJson("/api/coaches/$id", $this->unos(['first_name' => '', 'club_id' => $this->klubDrugogSaveza]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['first_name', 'club_id']);
    }

    // ---------------------------------------------------------------- DELETE

    public function test_brisanje_trenera(): void
    {
        $id = $this->trener('Ivan', 'Horvat');

        $this->deleteJson("/api/coaches/$id")->assertNoContent();
        $this->assertDatabaseMissing('trener', ['id' => $id]);
    }

    public function test_brisanje_blokirano_ako_je_trener_upisan_na_utakmicu(): void
    {
        $id = $this->trener('Ivan', 'Horvat');
        [$utakmica, $selekcija] = $this->utakmica();
        DB::table('utakmica_trener')->insert([
            'id_utakmica' => $utakmica, 'id_selekcija' => $selekcija, 'id_trener' => $id, 'uloga' => 'Glavni',
        ]);

        $this->deleteJson("/api/coaches/$id")
            ->assertStatus(409)
            ->assertJsonPath('code', 'resource_in_use');
        $this->assertDatabaseHas('trener', ['id' => $id]);
    }

    /** Najmanji skup podataka potreban za jednu utakmicu. Vraća [id utakmice, id domaće selekcije]. */
    private function utakmica(): array
    {
        $kategorija = DB::table('kategorija')->insertGetId(['naziv' => 'U14', 'max_dob' => 14, 'id_savez' => $this->savez]);
        $sezona     = DB::table('sezona')->insertGetId(['naziv' => '2026/27', 'godina_pocetka' => 2026, 'godina_zavrsetka' => 2027, 'id_savez' => $this->savez]);
        $liga       = DB::table('liga')->insertGetId(['naziv' => 'Liga U14', 'id_kategorija' => $kategorija, 'id_savez' => $this->savez]);
        $izdanje    = DB::table('izdanje_lige')->insertGetId(['id_liga' => $liga, 'id_sezona' => $sezona]);
        $gostKlub   = DB::table('klub')->insertGetId(['naziv' => 'KK Ludbreg', 'id_savez' => $this->savez]);
        $domacin    = DB::table('selekcija')->insertGetId(['naziv' => 'KK Varaždin U14', 'id_klub' => $this->klub, 'id_kategorija' => $kategorija]);
        $gost       = DB::table('selekcija')->insertGetId(['naziv' => 'KK Ludbreg U14', 'id_klub' => $gostKlub, 'id_kategorija' => $kategorija]);

        $utakmica = DB::table('utakmica')->insertGetId([
            'broj_utakmice'        => 1,
            'id_izdanje_lige'      => $izdanje,
            'id_selekcija_domacin' => $domacin,
            'id_selekcija_gost'    => $gost,
            'datum_vrijeme'        => '2026-12-05 18:00:00',
        ]);

        return [$utakmica, $domacin];
    }
}
