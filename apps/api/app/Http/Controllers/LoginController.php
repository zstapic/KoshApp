<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Models\Korisnik;
use Illuminate\Support\Facades\Hash;

class LoginController extends Controller
{
    public function Login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'max:100'],
            'client' => ['required', 'in:web,tablet'],
        ]);

        $user = Korisnik::where('korisnicko_ime', $data['username'])->first();

        if (! $user || ! Hash::check($data['password'], $user->lozinka_hash)) {
            return response()->json([
                'message' => 'Pogrešno korisničko ime ili lozinka.',
                'code' => 'invalid_credentials',
            ], 401);
        }

        if (! $user->aktivan) {
            return response()->json([
                'message' => 'Račun nije aktiviran.',
                'code' => 'account_inactive',
            ], 401);
        }

        $allowedRoles = $data['client'] === 'tablet' ? ['Zapisnicar'] : ['AdminSaveza', 'SuperAdmin'];
        if (! in_array($user->uloga, $allowedRoles, true)) {
            return response()->json([
                'message' => 'Ova uloga se ne može prijaviti na ovaj klijent.',
                'code' => 'role_not_allowed_on_client',
            ], 403);
        }
        
        $token = $user->createToken( $data['device_name'], ['*'], now()->addDays(7));
        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at,
            'user' => [
                'id' => $user->id,
                'username' => $user->korisnicko_ime,
                'role' => $user->uloga,
            ],
        ]);
    }

    public function Me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => [
                'id' => $user->id,
                'username' => $user->korisnicko_ime,
                'role' => $user->uloga,
            ],
        ]);
    }

    public function Logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(null, 204);
    }
}
