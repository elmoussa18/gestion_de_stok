<?php

namespace App\Http\Controllers\Administrateur;

use App\Exceptions\ErreurMetier;
use App\Http\Controllers\Controller;
use App\Models\JournalAudit;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlanController extends Controller
{
    private const REGLES = [
        'nom' => 'required|string|max:100',
        'frais_inscription' => 'required|numeric|min:0',
        'prix_annuel' => 'required|numeric|min:0',
        'jours_grace' => 'nullable|integer|min:0|max:90',
        'est_actif' => 'sometimes|boolean',
    ];

    public function index(): JsonResponse
    {
        return response()->json(Plan::query()->withCount('abonnements')->orderBy('nom')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(self::REGLES);
        $data['jours_grace'] ??= 0;

        $plan = Plan::create($data);

        JournalAudit::enregistrer($request->user('administrateur'), 'plan.cree', $plan);

        return response()->json($plan, 201);
    }

    public function show(Plan $plan): JsonResponse
    {
        return response()->json($plan->loadCount('abonnements'));
    }

    /** Modifier un tarif n'affecte pas les abonnements déjà souscrits (prix_applique est figé). */
    public function update(Request $request, Plan $plan): JsonResponse
    {
        $rules = collect(self::REGLES)->map(fn ($r) => str_replace('required|', 'sometimes|', $r))->all();

        $plan->update($request->validate($rules));

        JournalAudit::enregistrer($request->user('administrateur'), 'plan.modifie', $plan);

        return response()->json($plan->fresh());
    }

    public function destroy(Request $request, Plan $plan): JsonResponse
    {
        if ($plan->abonnements()->exists()) {
            throw new ErreurMetier('PLAN_UTILISE', 'Ce plan a des abonnements : désactivez-le plutôt (est_actif = false).');
        }

        $plan->delete();

        JournalAudit::enregistrer($request->user('administrateur'), 'plan.supprime', $plan);

        return response()->json(['message' => 'Plan supprimé.']);
    }
}
