<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use App\Models\Utakmica;
use App\Models\Selekcija;
use App\Models\Sudac;
use App\Models\Dvorana;
use App\Models\KorisnikUlaz;
use App\Models\IzdanjeLige;

class MatchController extends Controller
{
    public function getPlayedMatches(Request $request)
    {
       return $this->upit($request)
        ->whereIn('status', ['Zavrsena', 'Predana'])
        ->get();
    }

     public function getUpcomingMatches(Request $request)
    {
        return $this->upit($request)
            ->whereIn('status', ['Zakazana', 'U_tijeku']) // Ako se aplikacija ugasi tijekom utakmice, ne može se više vratiti nazad zato je dodan (u tijeku)
            ->get();
    }

    private function upit(Request $request)
    {
        $podaci = $request->validate([
            'search' => 'nullable|string|max:100',
            'sort' => 'nullable|in:asc,desc',
        ]);

        $query = Utakmica::query()
            ->join('dvorana as d', 'd.id', '=', 'utakmica.id_dvorana')
            ->join('selekcija as sd', 'sd.id', '=', 'utakmica.id_selekcija_domacin')
            ->join('klub as kd', 'kd.id', '=', 'sd.id_klub')
            ->join('selekcija as sg', 'sg.id', '=', 'utakmica.id_selekcija_gost')
            ->join('klub as kg', 'kg.id', '=', 'sg.id_klub')
            ->select('utakmica.*')
            ->with([
                'dvorana',
                'selekcijaDomacin.klub',
                'selekcijaGost.klub',
            ])
            ->where('utakmica.id_zapisnicar', $request->user()->id);

        //pretrazivanje prema dvorani, gostu ili domacinu
        if (!empty($podaci['search'])) {
            $trazi = '%' . $podaci['search'] . '%';

            $query->where(function ($q) use ($trazi) {
                $q->where('kd.naziv', 'like', $trazi)
                  ->orWhere('kg.naziv', 'like', $trazi)
                  ->orWhere('d.naziv', 'like', $trazi);
            });
        }

        //sortiranje prema datumu i vremenu
        if (!empty($podaci['sort'])) {
            $query->orderBy('utakmica.datum_vrijeme', $podaci['sort'])
                  ->orderBy('utakmica.datum_vrijeme', $podaci['sort']);
        } else {
            $query->orderBy('utakmica.datum_vrijeme');
        }

        return $query;
    }



    //GET /matches
    public function index()
    {
        $utakmice = Utakmica::all();
        
        return response()->json([
            'data' => $utakmice->map(function ($utakmica) {
                return [
                    'id' => $utakmica->id,
                    'match_number' => $utakmica->broj_utakmice,
                    'round' => $utakmica->kolo,
                    'id_league' => $utakmica->id_izdanje_lige,
                    'id_host' => $utakmica->id_selekcija_domacin,
                    'id_guest' => $utakmica->id_selekcija_gost,
                    'date' => $utakmica->datum_vrijeme,
                    'id_hall' => $utakmica->id_dvorana,
                    'id_referee' => $utakmica->id_glavni_sudac,
                    'id_umpire1' => $utakmica->id_sudac_1,
                    'id_umpire2' => $utakmica->id_sudac_2,
                    'id_scribber' => $utakmica->id_zapisnicar,
                    'extra_scribber' => $utakmica->pomocni_zapisnicar,
                    'time_keeper' => $utakmica->mjeritelj_vremena,
                    'operater_24s' => $utakmica->operater_24s,
                    'status' => $utakmica->status,
                    'start' => $utakmica->pocetak,
                    'id_start_token' => $utakmica->id_token_pokretanja,
                    'finish' => $utakmica->zavrsetak,
                    'result_host' => $utakmica->rezultat_domacin,
                    'result_guest' => $utakmica->rezultat_gost,
                    'protest' => $utakmica->prosvjed,
                    'protest_footnote' => $utakmica->prosvjed_napomena,
                ];
            }),
            'meta' => ['page' => 1, 'per_page' => 25, 'total' => count($utakmice), 'last_page' => 1],
        ]);
    }

    //POST /matches
    public function store(Request $request)
    {
        $data = $request->validate([
            'match_number' => ['required', 'int'],
            'round' => ['required', 'int', 'max:15'],
            'id_league'=>['required','int'],
            'id_host' => ['required', 'int'],
            'id_guest' => ['required', 'int'],
            'date' => ['required', 'date', 'after_or_equal:today'],
            'id_hall' => ['required', 'int'],
            'id_referee' => ['required', 'int'],
            'id_umpire1' => ['nullable', 'int'],
            'id_umpire2' => ['nullable', 'int'],
            'id_scribber' => ['required', 'int'],
            'extra_scribber' => ['nullable', 'string', 'max:150'],
            'time_keeper' => ['nullable', 'string', 'max:150'],
            'operater_24s' => ['nullable', 'string', 'max:150'],
        ]);

        if(!($provjera=Selekcija::where('id', $data['id_host'])->exists())){
            return response()->json([
                'message' => 'Selekcija domaćina ne postoji u bazi podataka.',
                'code' => 'validation_error',
            ], 422);
        }

        if(!($provjera=Selekcija::where('id', $data['id_guest'])->exists())){
            return response()->json([
                'message' => 'Selekcija gosta ne postoji u bazi podataka.',
                'code' => 'validation_error',
            ], 422);
        }

        if(!($provjera=IzdanjeLige::where('id', $data['id_league'])->exists())){
            return response()->json([
                'message' => 'Izdanje lige ne postoji u bazi podataka.',
                'code' => 'validation_error',
            ], 422);
        }

        if(!($provjera=Dvorana::where('id', $data['id_hall'])->exists())){
            return response()->json([
                'message' => 'Ta dvorana ne postoji u bazi podataka.',
                'code' => 'validation_error',
            ], 422);
        }

        if(!($provjera=KorisnikUlaz::where('id', $data['id_scribber'])->exists())){
            return response()->json([
                'message' => 'Taj zapisničar ne postoji u bazi podataka.',
                'code' => 'validation_error',
            ], 422);
        }
        else{
            $provjeraZ=KorisnikUlaz::where('id', $data['id_scribber'])->get();
            if($provjeraZ[0]['uloga']!="Zapisnicar"){
                    return response()->json([
                    'message' => 'Taj korisnik nije zapisničar.',
                    'code' => 'validation_error',
                ], 422);
            }
        }
        
        if(!($provjera=Sudac::where('id', $data['id_referee'])->exists())){
            return response()->json([
                'message' => 'Glavni sudac ne postoji u bazi podataka.',
                'code' => 'validation_error',
            ], 422);
        }

        $data += ['id_umpire1' => null, 'id_umpire2' => null, 'extra_scribber' => null, 'time_keeper' => null, 'operater_24s' => null];

        if($data['id_umpire1']!=null && !($provjera=Sudac::where('id', $data['id_umpire1'])->exists())){
            return response()->json([
                'message' => 'Pomoćni sudac 1 ne postoji u bazi podataka.',
                'code' => 'validation_error',
            ], 422);
        }

        if($data['id_umpire2']!=null && !($provjera=Sudac::where('id', $data['id_umpire2'])->exists())){
            return response()->json([
                'message' => 'Pomoćni sudac 2 ne postoji u bazi podataka.',
                'code' => 'validation_error',
            ], 422);
        }


        if($provjera=Utakmica::where('broj_utakmice', $data['match_number'])->exists()){
            return response()->json([
                'message' => 'Utakmica sa tim brojem utakmice već postoji.',
                'code' => 'validation_error',
            ], 422);
        }

        if($data['id_host']==$data['id_guest']){
            return response()->json([
                'message' => 'Selekcija domaćina i Selekcija gosta ne smiju biti identične.',
                'code' => 'validation_error',
            ], 422);
        }

        $selekD = Selekcija::where('id',$data['id_host'])->get();
        $selekG = Selekcija::where('id',$data['id_guest'])->get();

        if($selekD[0]['id_kategorija']!=$selekG[0]['id_kategorija']){
            return response()->json([
                'message' => 'Selekcija domaćina i Selekcija gosta moraju biti u istoj kategoriji.',
                'code' => 'validation_error',
            ], 422);
        }

        if($data['id_referee']==$data['id_umpire1'] || $data['id_referee']==$data['id_umpire2'] || ($data['id_umpire2']==$data['id_umpire1'] 
        && $data['id_umpire2']!=null && $data['id_umpire1']!=null)){
            return response()->json([
                'message' => 'Jedan sudac ne smije biti na više pozicija.',
                'code' => 'validation_error',
            ], 422);
        }




        $utakmica = Utakmica::create([
            'broj_utakmice'    => $data['match_number'],
            'kolo'    => $data['round'],
            'id_izdanje_lige'=>$data['id_league'],
            'id_selekcija_domacin'=> $data['id_host'],
            'id_selekcija_gost'=> $data['id_guest'],
            'datum_vrijeme'=> $data['date'],
            'id_dvorana'=> $data['id_hall'],
            'id_glavni_sudac'=> $data['id_referee'],
            'id_sudac_1'=> $data['id_umpire1'] ?? null,
            'id_sudac_2'=> $data['id_umpire2'] ?? null,
            'id_zapisnicar'=> $data['id_scribber'],
            'pomocni_zapisnicar'=> $data['extra_scribber'] ?? null,
            'mjeritelj_vremena'=> $data['time_keeper'] ?? null,
            'operater_24s'=> $data['operater_24s'] ?? null,
            'status'=> 'Zakazana',
            'pocetak'=> NULL,
            'id_token_pokretanja'=> NULL,
            'zavrsetak'=> NULL,
            'rezultat_domacin'=> 0,
            'rezultat_gost'=> 0,
            'prosvjed'=> 0,
            'prosvjed_napomena'=> "",
        ]);

        return response()->json([
            'data' => [
                'id' => $utakmica->id,
                'match_number' => $utakmica->broj_utakmice,
                'round' => $utakmica->kolo,
                'id_league' => $utakmica->id_izdanje_lige,
                'id_host' => $utakmica->id_selekcija_domacin,
                'id_guest' => $utakmica->id_selekcija_gost,
                'date' => $utakmica->datum_vrijeme,
                'id_hall' => $utakmica->id_dvorana,
                'id_referee' => $utakmica->id_glavni_sudac,
                'id_umpire1' => $utakmica->id_sudac_1,
                'id_umpire2' => $utakmica->id_sudac_2,
                'id_scribber' => $utakmica->id_zapisnicar,
                'extra_scribber' => $utakmica->pomocni_zapisnicar,
                'time_keeper' => $utakmica->mjeritelj_vremena,
                'operater_24s' => $utakmica->operater_24s,
                'status' => $utakmica->status,
                'start' => $utakmica->pocetak,
                'id_start_token' => $utakmica->id_token_pokretanja,
                'finish' => $utakmica->zavrsetak,
                'result_host' => $utakmica->rezultat_domacin,
                'result_guest' => $utakmica->rezultat_gost,
                'protest' => $utakmica->prosvjed,
                'protest_footnote' => $utakmica->prosvjed_napomena,
            ],
        ], 201);
    }

    //GET /matches/{match}
    public function show(string $id)
    {
        $utakmica = Utakmica::find($id);

        if (!$utakmica) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        return response()->json([
            'data' => [
                'id' => $utakmica->id,
                'match_number' => $utakmica->broj_utakmice,
                'round' => $utakmica->kolo,
                'id_league' => $utakmica->id_izdanje_lige,
                'id_host' => $utakmica->id_selekcija_domacin,
                'id_guest' => $utakmica->id_selekcija_gost,
                'date' => $utakmica->datum_vrijeme,
                'id_hall' => $utakmica->id_dvorana,
                'id_referee' => $utakmica->id_glavni_sudac,
                'id_umpire1' => $utakmica->id_sudac_1,
                'id_umpire2' => $utakmica->id_sudac_2,
                'id_scribber' => $utakmica->id_zapisnicar,
                'extra_scribber' => $utakmica->pomocni_zapisnicar,
                'time_keeper' => $utakmica->mjeritelj_vremena,
                'operater_24s' => $utakmica->operater_24s,
                'status' => $utakmica->status,
                'start' => $utakmica->pocetak,
                'id_start_token' => $utakmica->id_token_pokretanja,
                'finish' => $utakmica->zavrsetak,
                'result_host' => $utakmica->rezultat_domacin,
                'result_guest' => $utakmica->rezultat_gost,
                'protest' => $utakmica->prosvjed,
                'protest_footnote' => $utakmica->prosvjed_napomena,
            ],
        ], 200);
    }

    //PUT /matches/{match}
    public function update(Request $request, string $id)
    {
        $utakmica = Utakmica::find($id);

        if (!$utakmica) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        $data = $request->validate([
            'match_number' => ['required', 'int', 'max:100000'],
            'round' => ['required', 'int', 'max:15'],
            'id_league'=>['required','int'],
            'id_host' => ['required', 'int'],
            'id_guest' => ['required', 'int'],
            'date' => ['required', 'date'],
            'id_hall' => ['required', 'int'],
            'id_referee' => ['required', 'int'],
            'id_umpire1' => ['nullable', 'int'],
            'id_umpire2' => ['nullable', 'int'],
            'id_scribber' => ['required', 'int'],
            'extra_scribber' => ['nullable', 'string', 'max:150'],
            'time_keeper' => ['nullable', 'string', 'max:150'],
            'operater_24s' => ['nullable', 'string', 'max:150'],
        ]);

        if(!($provjera=Selekcija::where('id', $data['id_host'])->exists())){
            return response()->json([
                'message' => 'Selekcija domaćina ne postoji u bazi podataka.',
                'code' => 'validation_error',
            ], 422);
        }

        if(!($provjera=Selekcija::where('id', $data['id_guest'])->exists())){
            return response()->json([
                'message' => 'Selekcija gosta ne postoji u bazi podataka.',
                'code' => 'validation_error',
            ], 422);
        }

        if(!($provjera=IzdanjeLige::where('id', $data['id_league'])->exists())){
            return response()->json([
                'message' => 'Izdanje lige ne postoji u bazi podataka.',
                'code' => 'validation_error',
            ], 422);
        }

        if(!($provjera=Dvorana::where('id', $data['id_hall'])->exists())){
            return response()->json([
                'message' => 'Ta dvorana ne postoji u bazi podataka.',
                'code' => 'validation_error',
            ], 422);
        }

        if(!($provjera=KorisnikUlaz::where('id', $data['id_scribber'])->exists())){
            return response()->json([
                'message' => 'Taj zapisničar ne postoji u bazi podataka.',
                'code' => 'validation_error',
            ], 422);
        }
        else{
            $provjeraZ=KorisnikUlaz::where('id', $data['id_scribber'])->get();
            if($provjeraZ[0]['uloga']!="Zapisnicar"){
                    return response()->json([
                    'message' => 'Taj korisnik nije zapisničar.',
                    'code' => 'validation_error',
                ], 422);
            }
        }
        
        if(!($provjera=Sudac::where('id', $data['id_referee'])->exists())){
            return response()->json([
                'message' => 'Glavni sudac ne postoji u bazi podataka.',
                'code' => 'validation_error',
            ], 422);
        }

        $data += ['id_umpire1' => null, 'id_umpire2' => null, 'extra_scribber' => null, 'time_keeper' => null, 'operater_24s' => null];

        if($data['id_umpire1']!=null && !($provjera=Sudac::where('id', $data['id_umpire1'])->exists())){
            return response()->json([
                'message' => 'Pomoćni sudac 1 ne postoji u bazi podataka.',
                'code' => 'validation_error',
            ], 422);
        }

        if($data['id_umpire2']!=null && !($provjera=Sudac::where('id', $data['id_umpire2'])->exists())){
            return response()->json([
                'message' => 'Pomoćni sudac 2 ne postoji u bazi podataka.',
                'code' => 'validation_error',
            ], 422);
        }

        if(Utakmica::where('broj_utakmice', $data['match_number'])->exists()){
            $provjera = Utakmica::where('broj_utakmice',$data['match_number'])->get();
            if($id!=$provjera[0]['id']){
                return response()->json([
                    'message' => 'Već postoji utakmica sa tim brojem utakmice.',
                    'code' => 'validation_error',
                ], 422);
            }
        }
        

        if($data['id_host']==$data['id_guest']){
            return response()->json([
                'message' => 'Selekcija domaćina i Selekcija gosta ne smiju biti identične.',
                'code' => 'validation_error',
            ], 422);
        }

        $selekD = Selekcija::where('id',$data['id_host'])->get();
        $selekG = Selekcija::where('id',$data['id_guest'])->get();

        if($selekD[0]['id_kategorija']!=$selekG[0]['id_kategorija']){
            return response()->json([
                'message' => 'Selekcija domaćina i Selekcija gosta moraju biti u istoj kategoriji.',
                'code' => 'validation_error',
            ], 422);
        }

        $utakmica->update([
            'broj_utakmice'=> $data['match_number'],
            'kolo'=> $data['round'],
            'id_izdanje_lige'=>$data['id_league'],
            'id_selekcija_domacin'=> $data['id_host'],
            'id_selekcija_gost'=> $data['id_guest'],
            'datum_vrijeme'=> $data['date'],
            'id_dvorana'=> $data['id_hall'],
            'id_glavni_sudac'=> $data['id_referee'],
            'id_sudac_1'=> $data['id_umpire1'] ?? null,
            'id_sudac_2'=> $data['id_umpire2'] ?? null,
            'id_zapisnicar'=> $data['id_scribber'],
            'pomocni_zapisnicar'=> $data['extra_scribber'] ?? null,
            'mjeritelj_vremena'=> $data['time_keeper'] ?? null,
            'operater_24s'=> $data['operater_24s'] ?? null,
        ]); 
       
        return response()->json([
            'data' => [
                'id' => $utakmica->id,
                'match_number' => $utakmica->broj_utakmice,
                'round' => $utakmica->kolo,
                'id_league' => $utakmica->id_izdanje_lige,
                'id_host' => $utakmica->id_selekcija_domacin,
                'id_guest' => $utakmica->id_selekcija_gost,
                'date' => $utakmica->datum_vrijeme,
                'id_hall' => $utakmica->id_dvorana,
                'id_referee' => $utakmica->id_glavni_sudac,
                'id_umpire1' => $utakmica->id_sudac_1,
                'id_umpire2' => $utakmica->id_sudac_2,
                'id_scribber' => $utakmica->id_zapisnicar,
                'extra_scribber' => $utakmica->pomocni_zapisnicar,
                'time_keeper' => $utakmica->mjeritelj_vremena,
                'operater_24s' => $utakmica->operater_24s,
                'status' => $utakmica->status,
                'start' => $utakmica->pocetak,
                'id_start_token' => $utakmica->id_token_pokretanja,
                'finish' => $utakmica->zavrsetak,
                'result_host' => $utakmica->rezultat_domacin,
                'result_guest' => $utakmica->rezultat_gost,
                'protest' => $utakmica->prosvjed,
                'protest_footnote' => $utakmica->prosvjed_napomena,
            ],
        ], 200);
    }

    //DELETE /matches/{match}
    public function destroy(string $id)
    {
        $utakmica = Utakmica::find($id);

        if (!$utakmica) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        try {
            $utakmica->delete();
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                return response()->json([
                    'message' => 'Utakmica se ne može obrisati jer se još koristi.',
                    'code'    => 'resource_in_use',
                ], 409);
            }
            throw $e;
        }

        return response()->noContent();  // 204
    }
}
