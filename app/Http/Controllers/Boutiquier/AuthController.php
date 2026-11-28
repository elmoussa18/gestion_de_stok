<?php

namespace App\Http\Controllers\Boutiquier;

use App\Exceptions\ErreurMetier;
use App\Http\Controllers\Controller;
use App\Models\Boutiquier;
use App\Support\Photos;
use App\Support\Telephone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    /**
     * Ordre des vérifications : identifiants → compte → boutique → abonnement.
     * Chaque échec renvoie son propre code pour que l'application affiche le bon écran.
     */
    public function connexion(Request $request): JsonResponse
    {
        $data = $request->validate([
            'telephone' => 'required|string|max:30',
            'mot_de_passe' => 'required|string',
            'appareil' => 'nullable|string|max:100',
        ]);

        $boutiquier = Boutiquier::where('telephone', Telephone::normaliser($data['telephone']))->first();

        if (! $boutiquier || ! Hash::check($data['mot_de_passe'], $boutiquier->mot_de_passe)) {
            throw new ErreurMetier('IDENTIFIANTS_INVALIDES', 'Téléphone ou mot de passe incorrect.', 401);
        }

        if ($code = $boutiquier->codeBlocage()) {
            throw ErreurMetier::blocage($code);
        }

        $boutiquier->enregistrerConnexion();

        $token = $boutiquier->createToken($data['appareil'] ?? 'mobile', ['boutiquier'])->plainTextToken;

        return response()->json(['token' => $token] + $this->contexte($boutiquier));
    }

    public function deconnexion(Request $request): JsonResponse
    {
        $this->boutiquier($request)->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnecté.']);
    }

    public function moi(Request $request): JsonResponse
    {
        return response()->json($this->contexte($this->boutiquier($request)));
    }

    public function changerMotDePasse(Request $request): JsonResponse
    {
        $boutiquier = $this->boutiquier($request);

        $data = $request->validate([
            'mot_de_passe_actuel' => 'required|string',
            'nouveau_mot_de_passe' => ['required', 'string', 'confirmed', 'different:mot_de_passe_actuel', Password::min(8)],
        ]);

        if (! Hash::check($data['mot_de_passe_actuel'], $boutiquier->mot_de_passe)) {
            throw new ErreurMetier('MOT_DE_PASSE_ACTUEL_INCORRECT', 'Le mot de passe actuel est incorrect.');
        }

        $boutiquier->forceFill([
            'mot_de_passe' => $data['nouveau_mot_de_passe'],
            'doit_changer_mot_de_passe' => false,
        ])->save();

        $boutiquier->tokens()->where('id', '!=', $boutiquier->currentAccessToken()->id)->delete();

        return response()->json(['message' => 'Mot de passe modifié.']);
    }

    public function photo(Request $request): JsonResponse
    {
        $request->validate(['photo' => Photos::REGLE]);

        $boutiquier = $this->boutiquier($request);
        $boutiquier->remplacerPhoto(Photos::stocker($request->file('photo'), 'boutiquiers'));

        return response()->json($boutiquier->fresh());
    }

    public function supprimerPhoto(Request $request): JsonResponse
    {
        $boutiquier = $this->boutiquier($request);
        $boutiquier->remplacerPhoto(null);

        return response()->json($boutiquier->fresh());
    }

    private function contexte(Boutiquier $boutiquier): array
    {
        $boutique = $boutiquier->boutique;
        $abonnement = $boutique->abonnementCourant()->with('plan')->first();

        return [
            'boutiquier' => $boutiquier,
            'boutique' => $boutique,
            'doit_changer_mot_de_passe' => (bool) $boutiquier->doit_changer_mot_de_passe,
            'abonnement' => $abonnement ? [
                'fin_at' => $abonnement->fin_at->toDateString(),
                'jours_grace' => (int) ($abonnement->plan?->jours_grace ?? 0),
                'en_grace' => $abonnement->estEnGrace(),
                'jours_restants' => $abonnement->joursRestants(),
            ] : null,
        ];
    }
}
