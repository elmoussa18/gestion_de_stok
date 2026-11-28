<?php

namespace App\Http\Controllers\Administrateur;

use App\Http\Controllers\Controller;
use App\Models\Abonnement;
use App\Models\Boutique;
use App\Models\JournalAudit;
use App\Models\Plan;
use App\Services\AbonnementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AbonnementController extends Controller
{
    public function __construct(private AbonnementService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $q = Abonnement::query()->with(['boutique:id,nom', 'plan:id,nom'])->orderByDesc('debut_at');

        if ($id = $request->query('boutique_id')) {
            $q->where('boutique_id', $id);
        }
        if ($statut = $request->query('statut')) {
            $q->where('statut', $statut);
        }

        return response()->json($q->paginate(20));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'boutique_id' => 'required|uuid|exists:boutiques,id',
            'plan_id' => 'required|uuid|exists:plans,id',
            'debut_at' => 'nullable|date',
        ]);

        $abonnement = $this->service->souscrire(
            Boutique::findOrFail($data['boutique_id']),
            Plan::findOrFail($data['plan_id']),
            $request->user('administrateur'),
            isset($data['debut_at']) ? Carbon::parse($data['debut_at']) : null,
        );

        JournalAudit::enregistrer($request->user('administrateur'), 'abonnement.souscrit', $abonnement, null, $abonnement->only(['debut_at', 'fin_at', 'prix_applique']), $abonnement->boutique_id);

        return response()->json($abonnement->load('plan'), 201);
    }

    public function renouveler(Request $request, Abonnement $abonnement): JsonResponse
    {
        $data = $request->validate(['plan_id' => 'nullable|uuid|exists:plans,id']);

        $nouveau = $this->service->renouveler(
            $abonnement,
            $request->user('administrateur'),
            isset($data['plan_id']) ? Plan::findOrFail($data['plan_id']) : null,
        );

        JournalAudit::enregistrer($request->user('administrateur'), 'abonnement.renouvele', $nouveau, null, $nouveau->only(['debut_at', 'fin_at']), $nouveau->boutique_id);

        return response()->json($nouveau->load('plan'), 201);
    }

    public function annuler(Request $request, Abonnement $abonnement): JsonResponse
    {
        $data = $request->validate(['motif' => 'required|string|max:500']);

        $this->service->annuler($abonnement, $data['motif']);

        JournalAudit::enregistrer($request->user('administrateur'), 'abonnement.annule', $abonnement, null, ['motif' => $data['motif']], $abonnement->boutique_id);

        return response()->json($abonnement->fresh());
    }
}
