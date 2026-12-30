<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// KOSH-75: pomoćni trener koji je isključen (diskvalifikacija klupe se upisuje kao B glavnom treneru,
// a ovaj stupac čuva tko je isključen). Za igrača s klupe koristi se postojeći stupac id_igrac.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aktivnost', function (Blueprint $table) {
            $table->foreignId('id_pomocni_trener')->nullable()->constrained('trener');
        });
    }

    public function down(): void
    {
        Schema::table('aktivnost', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_pomocni_trener');
        });
    }
};
