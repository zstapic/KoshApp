<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use App\Models\Dvorana;

class HallController extends Controller
{
    //GET /halls
    public function index()
    {
        $dvorane = Dvorana::all();
        
        return response()->json([
            'data' => $dvorane->map(function ($dvorana) {
                return [
                    'id' => $dvorana->id,
                    'name' => $dvorana->naziv,
                    'location' => $dvorana->mjesto,
                ];
            }),
            'meta' => ['page' => 1, 'per_page' => 25, 'total' => count($dvorane), 'last_page' => 1],
        ]);
    }

    //POST /halls
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'location' => ['required', 'string', 'max:100']
        ]);

        $dvorana = Dvorana::create([
            'naziv'    => $data['name'],
            'mjesto'    => $data['location'],
            'id_savez' => 1, // TODO: zamijeniti s $request->user()->id_savez kad bude prijava
        ]);

        return response()->json([
            'data' => [
                'id' => $dvorana->id, 
                'name' => $dvorana->naziv,
                'location' => $dvorana->mjesto
            ],
        ], 201);
    }

    //GET /hall/{hall}
    public function show(string $id)
    {
        $dvorana = Dvorana::find($id);

        if (!$dvorana) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        return response()->json([
            'data' => [
                'id' => $dvorana->id,
                'name' => $dvorana->naziv,
                'location' => $dvorana->mjesto
            ],
        ], 200);
    }

    //PUT /hall/{hall}
    public function update(Request $request, string $id)
    {
        $dvorana = Dvorana::find($id);

        if (!$dvorana) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'location' => ['required', 'string', 'max:100']
        ]);

        $dvorana->update(['naziv' => $data['name'], 'mjesto' => $data['location']] );  //možda ne dela
       
        return response()->json([
            'data' => [
                'id'   => $dvorana->id,
                'name' => $dvorana->naziv,
                'location' => $dvorana->mjesto,
            ],
        ], 200);
    }

    //DELETE /hall/{hall}
    public function destroy(string $id)
    {
        $dvorana = Dvorana::find($id);

        if (!$dvorana) {
            return response()->json([
                'message' => 'Traženi zapis ne postoji.',
                'code' => 'not_found',
            ], 404);
        }

        try {
            $dvorana->delete();
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                return response()->json([
                    'message' => 'Dvorana se ne može obrisati jer se još koristi.',
                    'code'    => 'resource_in_use',
                ], 409);
            }
            throw $e;
        }

        return response()->noContent();  // 204
    }
}
