<?php

namespace App\Http\Controllers\Administrateur;

use App\Http\Controllers\Controller;
use App\Models\Boutique;
use App\Models\Boutiquier;
use App\Models\JournalAudit;
use App\Support\Photos;
use App\Support\Telephone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Gestion des comptes boutiquier par l'administrateur (les boutiquiers ne créent pas de comptes). */
class BoutiquierController extends Controller
{
    public function index(Boutique $boutique): JsonResponse
    {
        return response()->json($boutique->boutiquiers()->orderBy('nom')->get());
    }

    public function store(Request $request, Boutique $boutique): JsonResponse
    {
        $this->normaliser($request);

        $data = $request->validate([
            'nom' => 'required|string|max:150',
            'telephone' => ['required', 'string', 'max:30', Rule::unique('boutiquiers', 'telephone')->whereNull('deleted_at')],
            'email' => ['nullable', 'email', Rule::unique('boutiquiers', 'email')->whereNull('deleted_at')],
        ]);

        $motDePasse = Str::password(10, symbols: false);

        $boutiquier = Boutiquier::create($data + [
            'boutique_id' => $boutique->id,
            'mot_de_passe' => $motDePasse,
            'statut' => Boutiquier::STATUT_ACTIF,
            'doit_changer_mot_de_passe' => true,
        ]);

        JournalAudit::enregistrer($request->user('administrateur'), 'boutiquier.cree', $boutiquier, null, null, $boutique->id);

        return response()->json([
            'boutiquier' => $boutiquier,
            'mot_de_passe_temporaire' => $motDePasse, // affiché une seule fois
        ], 201);
    }

    public function show(Boutiquier $boutiquier): JsonResponse
    {
        return response()->json($boutiquier->load('boutique:id,nom,statut', 'suspenduPar:id,nom'));
    }

    public function update(Request $request, Boutiquier $boutiquier): JsonResponse
    {
        $this->normaliser($request);

        $data = $request->validate([
            'nom' => 'sometimes|string|max:150',
            'telephone' => ['sometimes', 'string', 'max:30', Rule::unique('boutiquiers', 'telephone')->whereNull('deleted_at')->ignore($boutiquier->id)],
            'email' => ['nullable', 'email', Rule::unique('boutiquiers', 'email')->whereNull('deleted_at')->ignore($boutiquier->id)],
        ]);

        $boutiquier->update($data);

        JournalAudit::enregistrer($request->user('administrateur'), 'boutiquier.modifie', $boutiquier, null, $data, $boutiquier->boutique_id);

        return response()->json($boutiquier->fresh());
    }

    public function suspendre(Request $request, Boutiquier $boutiquier): JsonResponse
    {
        $data = $request->validate(['motif' => 'required|string|max:500']);
        $admin = $request->user('administrateur');

        $boutiquier->suspendre($data['motif'], $admin);

        JournalAudit::enregistrer($admin, 'boutiquier.suspendu', $boutiquier, null, ['motif' => $data['motif']], $boutiquier->boutique_id);

        return response()->json($boutiquier->fresh());
    }

    public function activer(Request $request, Boutiquier $boutiquier): JsonResponse
    {
        $boutiquier->reactiver();

        JournalAudit::enregistrer($request->user('administrateur'), 'boutiquier.reactive', $boutiquier, null, null, $boutiquier->boutique_id);

        return response()->json($boutiquier->fresh());
    }

    public function reinitialiserMotDePasse(Request $request, Boutiquier $boutiquier): JsonResponse
    {
        $motDePasse = Str::password(10, symbols: false);

        $boutiquier->forceFill([
            'mot_de_passe' => $motDePasse,
            'doit_changer_mot_de_passe' => true,
        ])->save();

        $boutiquier->tokens()->delete(); // déconnexion immédiate

        JournalAudit::enregistrer($request->user('administrateur'), 'boutiquier.mot_de_passe_reinitialise', $boutiquier, null, null, $boutiquier->boutique_id);

        return response()->json(['mot_de_passe_temporaire' => $motDePasse]);
    }

    public function destroy(Request $request, Boutiquier $boutiquier): JsonResponse
    {
        $boutiquier->tokens()->delete();
        $boutiquier->delete();

        JournalAudit::enregistrer($request->user('administrateur'), 'boutiquier.supprime', $boutiquier, null, null, $boutiquier->boutique_id);

        return response()->json(['message' => 'Compte supprimé.']);
    }

    public function photo(Request $request, Boutiquier $boutiquier): JsonResponse
    {
        $request->validate(['photo' => Photos::REGLE]);

        $boutiquier->remplacerPhoto(Photos::stocker($request->file('photo'), 'boutiquiers'));

        return response()->json($boutiquier->fresh());
    }

    private function normaliser(Request $request): void
    {
        if ($request->has('telephone')) {
            $request->merge(['telephone' => Telephone::normaliser($request->input('telephone'))]);
        }
        if ($request->filled('email')) {
            $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        }
    }
}
