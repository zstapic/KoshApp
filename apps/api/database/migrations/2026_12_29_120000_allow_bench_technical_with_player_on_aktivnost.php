<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// KOSH-132: B za diskvalifikaciju igrača s klupe ima i glavnog trenera (id_trener) i igrača (id_igrac).
// Stara provjera dopušta samo jedno od to dvoje, pa je zamjenjujemo:
// oba stupca smiju biti popunjena samo za Tehnicka_B.
return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        // SQLite (testovi) nema ovu provjeru
        if (! in_array($driver, ['mysql', 'mariadb'])) {
            return;
        }

        DB::statement($driver === 'mariadb'
            ? 'ALTER TABLE aktivnost DROP CONSTRAINT aktivnost_igrac_ili_trener'
            : 'ALTER TABLE aktivnost DROP CHECK aktivnost_igrac_ili_trener');

        DB::statement("ALTER TABLE aktivnost ADD CONSTRAINT aktivnost_igrac_ili_trener CHECK (id_igrac IS NULL OR id_trener IS NULL OR tip = 'Tehnicka_B')");
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb'])) {
            return;
        }

        DB::statement($driver === 'mariadb'
            ? 'ALTER TABLE aktivnost DROP CONSTRAINT aktivnost_igrac_ili_trener'
            : 'ALTER TABLE aktivnost DROP CHECK aktivnost_igrac_ili_trener');

        DB::statement('ALTER TABLE aktivnost ADD CONSTRAINT aktivnost_igrac_ili_trener CHECK (id_igrac IS NULL OR id_trener IS NULL)');
    }
};
