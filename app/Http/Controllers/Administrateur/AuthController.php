<?php

namespace App\Http\Controllers\Administrateur;

use App\Exceptions\ErreurMetier;
use App\Http\Controllers\Controller;
use App\Models\Administrateur;
use App\Support\Photos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function connexion(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => 'required|email',
            'mot_de_passe' => 'required|string',
        ]);

        $admin = Administrateur::query()
            ->whereRaw('lower(email) = ?', [mb_strtolower($data['email'])])
            ->first();

        // Même message que le compte existe ou non : on ne révèle pas quels e-mails sont connus.
        if (! $admin || ! Hash::check($data['mot_de_passe'], $admin->mot_de_passe)) {
            throw new ErreurMetier('IDENTIFIANTS_INVALIDES', 'E-mail ou mot de passe incorrect.', 401);
        }

        if (! $admin->estActif()) {
            throw ErreurMetier::blocage('ADMIN_DESACTIVE');
        }

        $admin->enregistrerConnexion($request->ip());

        return response()->json([
            'token' => $admin->createToken('administrateur', ['administrateur'])->plainTextToken,
            'administrateur' => $admin,
        ]);
    }

    public function deconnexion(Request $request): JsonResponse
    {
        $request->user('administrateur')->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnecté.']);
    }

    public function moi(Request $request): JsonResponse
    {
        return response()->json($request->user('administrateur'));
    }

    public function changerMotDePasse(Request $request): JsonResponse
    {
        $admin = $request->user('administrateur');

        $data = $request->validate([
            'mot_de_passe_actuel' => 'required|string',
            'nouveau_mot_de_passe' => ['required', 'string', 'confirmed', 'different:mot_de_passe_actuel', Password::min(8)],
        ]);

        if (! Hash::check($data['mot_de_passe_actuel'], $admin->mot_de_passe)) {
            throw new ErreurMetier('MOT_DE_PASSE_ACTUEL_INCORRECT', 'Le mot de passe actuel est incorrect.');
        }

        $admin->update(['mot_de_passe' => $data['nouveau_mot_de_passe']]);

        // Les autres sessions sont fermées.
        $admin->tokens()->where('id', '!=', $admin->currentAccessToken()->id)->delete();

        return response()->json(['message' => 'Mot de passe modifié.']);
    }

    public function photo(Request $request): JsonResponse
    {
        $request->validate(['photo' => Photos::REGLE]);

        $admin = $request->user('administrateur');
        $admin->remplacerPhoto(Photos::stocker($request->file('photo'), 'administrateurs'));

        return response()->json($admin->fresh());
    }
}
