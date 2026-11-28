<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Validation\Rule;
use App\Models\Selekcija;

class ClubTeamController extends Controller
{
    //GET /club-teams?club_id=&category_id=&page=&per_page=
    public function index(Request $request)
    {
        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);

        // tablica selekcija nema id_savez, pa se savez provjerava preko kluba
        $query = Selekcija::with(['klub', 'kategorija'])
            ->whereHas('klub', function ($q) {
                $q->where('id_savez', $this->federationId());
            });

        if ($request->filled('club_id')) {
            $query->where('id_klub', (int) $request->query('club_id'));
        }
        if ($request->filled('category_id')) {
            $query->where('id_kategorija', (int) $request->query('category_id'));
        }

        $selekcije = $query->orderBy('naziv')->paginate($perPage);

        return response()->json([
            'data' => $selekcije->getCollection()->map(function ($selekcija) {
                return [
                    'id' => $selekcija->id,
                    'name' => $selekcija->naziv,
                    'club' => ['id' => $selekcija->klub->id, 'name' => $selekcija->klub->naziv],
                    'category' => ['id' => $selekcija->kategorija->id, 'name' => $selekcija->kategorija->naziv],
                ];
            })->values(),
            'meta' => [
                'page' => $selekcije->currentPage(),
                'per_page' => $selekcije->perPage(),
                'total' => $selekcije->total(),
                'last_page' => $selekcije->lastPage(),
            ],
        ]);
    }

    //POST /club-teams
    public function store(Request $request)
    {
        // klub i kategorija moraju pripadati istom savezu kao i korisnik
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'club_id' => ['required', 'integer',
                Rule::exists('klub', 'id')->where('id_savez', $this->federationId())],
            'category_id' => ['required', 'integer',
                Rule::exists('kategorija', 'id')->where('id_savez', $this->federationId())],
        ]);

        $selekcija = Selekcija::create([
            'naziv' => $data['name'],
            'id_klub' => $data['club_id'],
            'id_kategorija' => $data['category_id'],
        ]);

        $selekcija->load(['klub', 'kategorija']);

        return response()->json([
            'data' => [
                'id' => $selekcija->id,
                'name' => $selekcija->naziv,
                'club' => ['id' => $selekcija->klub->id, 'name' => $selekcija->klub->naziv],
                'category' => ['id' => $selekcija->kategorija->id, 'name' => $selekcija->kategorija->naziv],
            ],
        ], 201);
    }

    //GET /club-teams/{club_team}
    public function show(string $id)
    {
        $selekcija = Selekcija::with(['klub', 'kategorija'])
            ->whereHas('klub', function ($q) {
                $q->where('id_savez', $this->federationId());
            })
            ->find($id);

        if (!$selekcija) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        return response()->json([
            'data' => [
                'id' => $selekcija->id,
                'name' => $selekcija->naziv,
                'club' => ['id' => $selekcija->klub->id, 'name' => $selekcija->klub->naziv],
                'category' => ['id' => $selekcija->kategorija->id, 'name' => $selekcija->kategorija->naziv],
            ],
        ], 200);
    }

    //PUT /club-teams/{club_team}
    public function update(Request $request, string $id)
    {
        $selekcija = Selekcija::with(['klub', 'kategorija'])
            ->whereHas('klub', function ($q) {
                $q->where('id_savez', $this->federationId());
            })
            ->find($id);

        if (!$selekcija) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'club_id' => ['required', 'integer',
                Rule::exists('klub', 'id')->where('id_savez', $this->federationId())],
            'category_id' => ['required', 'integer',
                Rule::exists('kategorija', 'id')->where('id_savez', $this->federationId())],
        ]);

        $selekcija->update([
            'naziv' => $data['name'],
            'id_klub' => $data['club_id'],
            'id_kategorija' => $data['category_id'],
        ]);

        // klub i kategorija su se mogli promijeniti, pa ih ponovno učitamo
        $selekcija->load(['klub', 'kategorija']);

        return response()->json([
            'data' => [
                'id' => $selekcija->id,
                'name' => $selekcija->naziv,
                'club' => ['id' => $selekcija->klub->id, 'name' => $selekcija->klub->naziv],
                'category' => ['id' => $selekcija->kategorija->id, 'name' => $selekcija->kategorija->naziv],
            ],
        ], 200);
    }

    //DELETE /club-teams/{club_team}
    public function destroy(string $id)
    {
        $selekcija = Selekcija::whereHas('klub', function ($q) {
                $q->where('id_savez', $this->federationId());
            })
            ->find($id);

        if (!$selekcija) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        try {
            $selekcija->delete();
        } catch (QueryException $e) {
            // 23000 = povreda stranog ključa (selekcija je u ligi, na utakmici, u kadru...)
            if ($e->getCode() === '23000') {
                return response()->json([
                    'message' => 'Selekcija se ne može obrisati jer se još koristi.',
                    'code'    => 'resource_in_use',
                ], 409);
            }
            throw $e;
        }

        return response()->noContent();  // 204
    }
}