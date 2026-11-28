<?php

namespace App\Http\Controllers\Boutiquier;

use App\Http\Controllers\Controller;
use App\Models\Retour;
use App\Models\Vente;
use App\Services\RetourService;
use App\Services\StatistiqueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RetourController extends Controller
{
    public function index(Request $request, StatistiqueService $stats): JsonResponse
    {
        $request->validate([
            'du' => 'nullable|date_format:Y-m-d',
            'au' => 'nullable|date_format:Y-m-d',
        ]);

        $q = Retour::query()->with('lignes')->orderByDesc('retourne_at');

        if ($id = $request->query('vente_id')) {
            $q->where('vente_id', $id);
        }
        if ($request->query('du') || $request->query('au')) {
            $p = $stats->periode($this->boutique($request), $request->query('du'), $request->query('au'));
            $q->whereBetween('retourne_at', [$p['debut']->format('Y-m-d H:i:s'), $p['fin']->format('Y-m-d H:i:s')]);
        }

        return response()->json($q->paginate(30));
    }

    public function show(Retour $retour): JsonResponse
    {
        return response()->json($retour->load('lignes', 'vente:id,client_nom,total'));
    }

    /** Retour partiel : le client rend certains articles. */
    public function store(Request $request, Vente $vente, RetourService $service): JsonResponse
    {
        $data = $request->validate(RetourService::REGLES);

        $retour = $service->retourner($this->boutiquier($request), $vente->id, $data);

        return response()->json([
            'retour' => $retour,
            'vente' => $vente->fresh(['lignes', 'versements']),
        ], 201);
    }
}
