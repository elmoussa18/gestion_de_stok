<?php

namespace App\Http\Controllers\Administrateur;

use App\Exceptions\ErreurMetier;
use App\Http\Controllers\Controller;
use App\Models\Administrateur;
use App\Models\JournalAudit;
use App\Support\Telephone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AdministrateurController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Administrateur::query()->orderBy('nom');

        if ($statut = $request->query('statut')) {
            $q->where('statut', $statut);
        }

        return response()->json($q->paginate(20));
    }

    public function store(Request $request): JsonResponse
    {
        $this->normaliser($request);

        $data = $request->validate([
            'nom' => 'required|string|max:150',
            'email' => ['required', 'email', Rule::unique('administrateurs', 'email')->whereNull('deleted_at')],
            'telephone' => 'nullable|string|max:30',
            'mot_de_passe' => ['required', 'string', Password::min(8)],
        ]);

        $admin = Administrateur::create($data);

        JournalAudit::enregistrer($request->user('administrateur'), 'administrateur.cree', $admin);

        return response()->json($admin, 201);
    }

    public function show(Administrateur $administrateur): JsonResponse
    {
        return response()->json($administrateur);
    }

    public function update(Request $request, Administrateur $administrateur): JsonResponse
    {
        $this->normaliser($request);

        $data = $request->validate([
            'nom' => 'sometimes|string|max:150',
            'email' => ['sometimes', 'email', Rule::unique('administrateurs', 'email')->whereNull('deleted_at')->ignore($administrateur->id)],
            'telephone' => 'nullable|string|max:30',
            'mot_de_passe' => ['sometimes', 'string', Password::min(8)],
        ]);

        $administrateur->update($data);

        JournalAudit::enregistrer($request->user('administrateur'), 'administrateur.modifie', $administrateur);

        return response()->json($administrateur->fresh());
    }

    public function desactiver(Request $request, Administrateur $administrateur): JsonResponse
    {
        $this->verifierRetrait($request, $administrateur);

        $administrateur->desactiver();
        JournalAudit::enregistrer($request->user('administrateur'), 'administrateur.desactive', $administrateur);

        return response()->json($administrateur->fresh());
    }

    public function activer(Request $request, Administrateur $administrateur): JsonResponse
    {
        $administrateur->activer();
        JournalAudit::enregistrer($request->user('administrateur'), 'administrateur.active', $administrateur);

        return response()->json($administrateur->fresh());
    }

    public function destroy(Request $request, Administrateur $administrateur): JsonResponse
    {
        $this->verifierRetrait($request, $administrateur);

        $administrateur->tokens()->delete();
        $administrateur->delete();
        JournalAudit::enregistrer($request->user('administrateur'), 'administrateur.supprime', $administrateur);

        return response()->json(['message' => 'Administrateur supprimé.']);
    }

    /** On ne peut ni se retirer soi-même, ni retirer le dernier administrateur actif. */
    private function verifierRetrait(Request $request, Administrateur $cible): void
    {
        if ($cible->is($request->user('administrateur'))) {
            throw new ErreurMetier('AUTO_RETRAIT_INTERDIT', 'Vous ne pouvez pas désactiver ou supprimer votre propre compte.');
        }

        if ($cible->estActif() && Administrateur::where('statut', Administrateur::STATUT_ACTIF)->count() <= 1) {
            throw new ErreurMetier('DERNIER_ADMINISTRATEUR', 'Il doit rester au moins un administrateur actif.');
        }
    }

    private function normaliser(Request $request): void
    {
        if ($request->has('email')) {
            $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        }
        if ($request->has('telephone')) {
            $request->merge(['telephone' => Telephone::normaliser($request->input('telephone'))]);
        }
    }
}
