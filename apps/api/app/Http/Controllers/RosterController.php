<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Models\Igrac;
use App\Models\Selekcija;
use App\Models\Kategorija;

class RosterController extends Controller
{
    // GET /club-teams/{club_team}/rosters/{season}/players
    public function index(string $clubTeam, string $season)
    {
        $selekcija = Selekcija::whereHas('klub', function ($q) {
            $q->where('id_savez', $this->federationId());
        })
        ->find($clubTeam);

        if (!$selekcija) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        $sezona = DB::table('sezona')
            ->where('id', $season)
            ->where('id_savez', $this->federationId())
            ->first();

        if (!$sezona) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        // id-evi igrača upisanih u kadar ove selekcije u ovoj sezoni
        $idIgraca = DB::table('nastupa_za_selekciju')
            ->where('id_selekcija', $selekcija->id)
            ->where('id_sezona', $sezona->id)
            ->pluck('id_igrac');

        $igraci = Igrac::with('klub')
            ->whereIn('id', $idIgraca)
            ->orderBy('prezime')
            ->orderBy('ime')
            ->get();

        return response()->json([
            'data' => $igraci->map(function ($igrac) {
                return [
                    'id' => $igrac->id,
                    'first_name' => $igrac->ime,
                    'last_name' => $igrac->prezime,
                    'date_of_birth' => $igrac->datum_rodenja,
                    'license_number' => $igrac->broj_licence,
                    'club' => ['id' => $igrac->klub->id, 'name' => $igrac->klub->naziv],
                ];
            })->values(),
        ]);
    }

    // POST /club-teams/{club_team}/rosters/{season}/players
    public function store(Request $request, string $clubTeam, string $season)
    {
        $selekcija = Selekcija::with('kategorija')
            ->whereHas('klub', function ($q) {
                $q->where('id_savez', $this->federationId());
            })
            ->find($clubTeam);

        if (!$selekcija) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        $sezona = DB::table('sezona')
            ->where('id', $season)
            ->where('id_savez', $this->federationId())
            ->first();

        if (!$sezona) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        $data = $request->validate([
            'player_id' => ['required', 'integer'],
        ]);

        // igrač mora postojati i pripadati klubu iz našeg saveza
        $igrac = Igrac::with('klub')
            ->whereHas('klub', function ($q) {
                $q->where('id_savez', $this->federationId());
            })
            ->find($data['player_id']);

        if (!$igrac) {
            throw ValidationException::withMessages([
                'player_id' => 'Igrač ne postoji.',
            ]);
        }

        // igrač smije igrati samo za selekcije svog kluba
        if ((int) $igrac->id_klub !== (int) $selekcija->id_klub) {
            throw ValidationException::withMessages([
                'player_id' => 'Igrač nije iz istog kluba kao selekcija.',
            ]);
        }

        // TODO: pretpostavka, potvrditi sa savezom za koliko starijih kategorija smije igrač igrati
        $dopustenoStarijih = 1;

        // dob se računa od godine završetka sezone
        $dob = $sezona->godina_zavrsetka - Carbon::parse($igrac->datum_rodenja)->year;

        // sve kategorije saveza od najmlađe prema najstarijoj (seniori s max_dob = NULL idu na kraj)
        $kategorije = Kategorija::zaSavez($this->federationId())
            ->poDobi()
            ->get();

        // pozicija igračeve vlastite kategorije: prva kojoj dob stane u max_dob
        $svoja = $kategorije->search(fn ($k) => $k->max_dob === null || $k->max_dob >= $dob);
        // pozicija kategorije selekcije u koju ga upisujemo
        $cilj = $kategorije->search(fn ($k) => (int) $k->id === (int) $selekcija->id_kategorija);

        if ($svoja === false || $cilj === false) {
            throw ValidationException::withMessages(['player_id' => 'Ne mogu odrediti kategoriju igrača.']);
        }

        if ($cilj < $svoja) {
            throw ValidationException::withMessages(['player_id' => 'Igrač je prestar za kategoriju ove selekcije.']);
        }

        if ($cilj > $svoja + $dopustenoStarijih) {
            throw ValidationException::withMessages(['player_id' => 'Igrač je premlad za kategoriju ove selekcije.']);
        }

        // ista kombinacija (igrač, selekcija, sezona) ne smije dvaput
        $vecUpisan = DB::table('nastupa_za_selekciju')
            ->where('id_igrac', $igrac->id)
            ->where('id_selekcija', $selekcija->id)
            ->where('id_sezona', $sezona->id)
            ->exists();

        if ($vecUpisan) {
            throw ValidationException::withMessages([
                'player_id' => 'Igrač je već u kadru ove selekcije za tu sezonu.',
            ]);
        }

        DB::table('nastupa_za_selekciju')->insert([
            'id_igrac' => $igrac->id,
            'id_selekcija' => $selekcija->id,
            'id_sezona' => $sezona->id,
        ]);

        return response()->json([
            'data' => [
                'id' => $igrac->id,
                'first_name' => $igrac->ime,
                'last_name' => $igrac->prezime,
                'date_of_birth' => $igrac->datum_rodenja,
                'license_number' => $igrac->broj_licence,
                'club' => ['id' => $igrac->klub->id, 'name' => $igrac->klub->naziv],
            ],
        ], 201);
    }

    // DELETE /club-teams/{club_team}/rosters/{season}/players/{player}
    public function destroy(string $clubTeam, string $season, string $player)
    {
        $selekcija = Selekcija::whereHas('klub', function ($q) {
            $q->where('id_savez', $this->federationId());
        })
        ->find($clubTeam);

        if (!$selekcija) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        $sezona = DB::table('sezona')
            ->where('id', $season)
            ->where('id_savez', $this->federationId())
            ->first();

        if (!$sezona) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        // redak u kadru: igrač + ova selekcija + ova sezona
        $kadar = DB::table('nastupa_za_selekciju')
            ->where('id_igrac', $player)
            ->where('id_selekcija', $selekcija->id)
            ->where('id_sezona', $sezona->id);

        if (!$kadar->exists()) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        // blokirano ako je igrač u sastavu neke utakmice te selekcije u toj sezoni
        $naUtakmici = DB::table('utakmica_sastav')
            ->join('utakmica', 'utakmica.id', '=', 'utakmica_sastav.id_utakmica')
            ->join('izdanje_lige', 'izdanje_lige.id', '=', 'utakmica.id_izdanje_lige')
            ->where('utakmica_sastav.id_igrac', $player)
            ->where('utakmica_sastav.id_selekcija', $selekcija->id)
            ->where('izdanje_lige.id_sezona', $sezona->id)
            ->exists();

        if ($naUtakmici) {
            return response()->json([
                'message' => 'Igrač je prijavljen na utakmicu u ovoj sezoni i ne može se ukloniti iz kadra.',
                'code' => 'resource_in_use',
            ], 409);
        }

        $kadar->delete();

        return response()->noContent();  // 204
    }
}