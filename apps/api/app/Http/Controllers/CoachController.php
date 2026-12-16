<?php

namespace App\Http\Controllers;

use App\Models\Trener;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// KOSH-56 – treneri
class CoachController extends Controller
{
    //GET /coaches
    public function index(Request $request)
    {
        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);

        $query = Trener::with('klub')
            ->whereHas('klub', fn ($q) => $q->where('id_savez', $this->federationId()));

        if ($request->filled('club_id')) {
            $query->where('id_klub', $request->query('club_id'));
        }

        if ($request->filled('search')) {
            $s = '%' . $request->query('search') . '%';
            $query->where(fn ($q) => $q
                ->where('ime', 'like', $s)
                ->orWhere('prezime', 'like', $s)
                ->orWhere('broj_licence', 'like', $s));
        }

        $page = $query->orderBy('prezime')->orderBy('ime')->paginate($perPage);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($t) => $this->format($t))->values(),
            'meta' => [
                'page'      => $page->currentPage(),
                'per_page'  => $page->perPage(),
                'total'     => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    //POST /coaches
    public function store(Request $request)
    {
        $data = $this->validated($request);

        $trener = Trener::create($this->toDb($data));
        $trener->load('klub');

        return response()->json(['data' => $this->format($trener)], 201);
    }

    //GET /coaches/{coach}
    public function show(string $id)
    {
        $trener = $this->findForFederation($id);
        if (!$trener) return $this->notFound();

        return response()->json(['data' => $this->format($trener)]);
    }

    //PUT /coaches/{coach}
    public function update(Request $request, string $id)
    {
        $trener = $this->findForFederation($id);
        if (!$trener) return $this->notFound();

        $data = $this->validated($request);

        $trener->update($this->toDb($data));
        $trener->load('klub');

        return response()->json(['data' => $this->format($trener)]);
    }

    //DELETE /coaches/{coach}
    public function destroy(string $id)
    {
        $trener = $this->findForFederation($id);
        if (!$trener) return $this->notFound();

        try {
            $trener->delete();
        } catch (QueryException $e) {
            // 23000 = povreda stranog ključa (trener je upisan na utakmicu ili u događaj)
            if ($e->getCode() === '23000') {
                return response()->json([
                    'message' => 'Trener se ne može obrisati jer se još koristi.',
                    'code'    => 'resource_in_use',
                ], 409);
            }
            throw $e;
        }

        return response()->noContent();
    }

    //helper methods below

    private function validated(Request $request): array
    {
        return $request->validate([
            'first_name'     => ['required', 'string', 'max:100'],
            'last_name'      => ['required', 'string', 'max:100'],
            'license_number' => ['required', 'string', 'max:50'],
            'club_id'        => ['required', 'integer', Rule::exists('klub', 'id')->where('id_savez', $this->federationId())],
        ]);
    }

    private function toDb(array $data): array
    {
        return [
            'ime'          => $data['first_name'],
            'prezime'      => $data['last_name'],
            'broj_licence' => $data['license_number'],
            'id_klub'      => $data['club_id'],
        ];
    }

    private function format(Trener $t): array
    {
        return [
            'id'             => $t->id,
            'first_name'     => $t->ime,
            'last_name'      => $t->prezime,
            'license_number' => $t->broj_licence,
            'club'           => ['id' => $t->klub->id, 'name' => $t->klub->naziv],
        ];
    }

    private function findForFederation(string $id): ?Trener
    {
        return Trener::with('klub')
            ->whereHas('klub', fn ($q) => $q->where('id_savez', $this->federationId()))
            ->find($id);
    }

    private function notFound()
    {
        return response()->json([
            'message' => 'Traženi zapis ne postoji.',
            'code'    => 'not_found',
        ], 404);
    }
}
