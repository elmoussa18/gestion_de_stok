<?php

namespace App\Http\Controllers\Boutiquier;

use App\Http\Controllers\Controller;
use App\Models\Vente;
use App\Services\RetourService;
use App\Services\StatistiqueService;
use App\Services\VenteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VenteController extends Controller
{
    public function index(Request $request, StatistiqueService $stats): JsonResponse
    {
        $request->validate([
            'du' => 'nullable|date_format:Y-m-d',
            'au' => 'nullable|date_format:Y-m-d',
            'statut' => 'nullable|in:validee,annulee',
        ]);

        $q = Vente::query()->with('lignes')->orderByDesc('vendu_at');

        if ($statut = $request->query('statut')) {
            $q->where('statut', $statut);
        }
        if ($id = $request->query('client_id')) {
            $q->where('client_id', $id);
        }
        if ($request->has('emprunt')) {
            $q->where('est_emprunt', $request->boolean('emprunt'));
        }
        if ($request->boolean('a_verifier')) {
            $q->aVerifier();
        }
        if ($request->query('du') || $request->query('au')) {
            $p = $stats->periode($this->boutique($request), $request->query('du'), $request->query('au'));
            $q->whereBetween('vendu_at', [$p['debut']->format('Y-m-d H:i:s'), $p['fin']->format('Y-m-d H:i:s')]);
        }

        return response()->json($q->paginate(30));
    }

    public function show(Vente $vente): JsonResponse
    {
        return response()->json($vente->load('lignes', 'versements', 'retours.lignes', 'client:id,nom,telephone'));
    }

    /** Vente en ligne : le stock doit suffire. (Hors connexion : voir SyncController.) */
    public function store(Request $request, VenteService $service): JsonResponse
    {
        $data = $request->validate(VenteService::REGLES);

        $vente = $service->enregistrer($this->boutiquier($request), $data, horsLigne: false);

        return response()->json($vente, 201);
    }

    /** Annule toute la vente : articles remis en stock, dette effacée, acompte remboursé si besoin. */
    public function annuler(Request $request, Vente $vente, RetourService $service): JsonResponse
    {
        $data = $request->validate(RetourService::REGLES_ANNULATION);

        $retour = $service->annuler($this->boutiquier($request), $vente->id, $data);

        return response()->json([
            'retour' => $retour,
            'vente' => $vente->fresh(['lignes', 'versements']),
        ]);
    }
}
