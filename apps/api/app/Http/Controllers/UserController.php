<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use App\Models\KorisnikUlaz;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    //GET /users
    public function index()
    {
        $korisnici = KorisnikUlaz::all();
        
        return response()->json([
            'data' => $korisnici->map(function ($korisnik) {
                return [
                    'id' => $korisnik->id,
                    'username' => $korisnik->korisnicko_ime,
                    'role' => $korisnik->uloga,
                    'active' => $korisnik->aktivan
                ];
            }),
            'meta' => ['page' => 1, 'per_page' => 25, 'total' => count($korisnici), 'last_page' => 1],
        ]);
    }

    //POST /users
    public function store(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'role' => ['required', 'string', 'max:100'],
            'active' => ['required', 'int', 'max:1'],
            'password' => ['required', 'string', 'max:255']
        ]);

        $korisnik = KorisnikUlaz::create([
            'korisnicko_ime'    => $data['username'],
            'uloga'    => $data['role'],
            'id_savez' => 1, // TODO: zamijeniti s $request->user()->id_savez kad bude prijava
            'active'=>$data['active'],
            'lozinka_hash'=>Hash::make($data['password']),
        ]);

        return response()->json([
            'data' => [
                'id' => $korisnik->id, 
                'username' => $korisnik->korisnicko_ime,
                'role' => $korisnik->uloga,
                'active' => $korisnik->aktivan
            ],
        ], 201);
    }

    //GET /user/{user}
    public function show(string $id)
    {
        $korisnik = KorisnikUlaz::find($id);

        if (!$korisnik) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        return response()->json([
            'data' => [
                'id' => $korisnik->id,
                'username' => $korisnik->korisnicko_ime,
                'role' => $korisnik->uloga,
                'active' => $korisnik->aktivan,
            ],
        ], 200);
    }

    //PUT /user/{user}
    public function update(Request $request, string $id)
    {
        $korisnik = KorisnikUlaz::find($id);

        if (!$korisnik) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        if(!$request['password']){
            $data = $request->validate([
                'username' => ['required', 'string', 'max:100'],
                'role' => ['required', 'string', 'max:100'],
                'active' => ['required', 'int', 'max:1'],
            ]);



            $korisnik->update([
                'korisnicko_ime' => $data['username'], 
                'uloga' => $data['role'],
                'aktivan' => $data['active'],
            ], );
        }
        else{
            $data = $request->validate([
                'username' => ['required', 'string', 'max:100'],
                'role' => ['required', 'string', 'max:100'],
                'active' => ['required', 'int', 'max:1'],
                'password'=>['required', 'string', 'max:255'],
            ]);



            $korisnik->update([
                'korisnicko_ime' => $data['username'], 
                'uloga' => $data['role'],
                'aktivan' => $data['active'],
                'lozinka_hash'=>Hash::make($data['password'])
            ], );
        }
        

        
       
        return response()->json([
            'data' => [
                'id'   => $korisnik->id,
                'username' => $korisnik->korisnicko_ime,
                'role' => $korisnik->uloga,
                'active' => $korisnik->aktivan,
            ],
        ], 200);
    }

    //PUT /users/{user}
    public function updateBl(Request $request, string $id)
    {
        $korisnik = KorisnikUlaz::find($id);

        if (!$korisnik) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        $data = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'role' => ['required', 'string', 'max:100'],
            'active' => ['required', 'int', 'max:1'],
        ]);

        $korisnik->update([
            'korisnicko_ime' => $data['username'], 
            'uloga' => $data['role'],
            'aktivan' => $data['active']
            ], );
       
        return response()->json([
            'data' => [
                'id'   => $korisnik->id,
                'username' => $korisnik->korisnicko_ime,
                'role' => $korisnik->uloga,
                'active' => $korisnik->aktivan,
            ],
        ], 200);
    }

    //DELETE /user/{user}
    public function destroy(string $id)
    {
        $korisnik = KorisnikUlaz::find($id);

        if (!$korisnik) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        try {
            $korisnik->delete();
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                return response()->json([
                    'message' => 'Korisnik se ne može obrisati jer se još koristi.',
                    'code'    => 'resource_in_use',
                ], 409);
            }
            throw $e;
        }

        return response()->noContent();  // 204
    }
}
