<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// KOSH-126: trag poništenja događaja (kada i tko je poništio).
// Poništeni događaj ostaje u tablici s ponisten = 1, a ova dva stupca su njegov revizijski trag.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aktivnost', function (Blueprint $table) {
            $table->dateTime('ponisten_u')->nullable();
            $table->foreignId('ponistio_korisnik')->nullable()->constrained('korisnik');
        });
    }

    public function down(): void
    {
        Schema::table('aktivnost', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ponistio_korisnik');
            $table->dropColumn('ponisten_u');
        });
    }
};