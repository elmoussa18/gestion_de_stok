<?php

namespace App\Http\Controllers\Boutiquier;

use App\Http\Controllers\Controller;
use App\Models\MouvementStock;
use App\Services\StatistiqueService;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MouvementStockController extends Controller
{
    public function index(Request $request, StatistiqueService $stats): JsonResponse
    {
        $request->validate([
            'du' => 'nullable|date_format:Y-m-d',
            'au' => 'nullable|date_format:Y-m-d',
            'type' => 'nullable|in:entree,inventaire,deterioration,vente,retour',
        ]);

        $q = MouvementStock::query()
            ->with('produit:id,nom,unite_base')
            ->orderByDesc('occurred_at')
            ->orderByDesc('seq');

        if ($id = $request->query('produit_id')) {
            $q->where('produit_id', $id);
        }
        if ($type = $request->query('type')) {
            $q->where('type', $type);
        }
        if ($request->query('du') || $request->query('au')) {
            $p = $stats->periode($this->boutique($request), $request->query('du'), $request->query('au'));
            $q->whereBetween('occurred_at', [$p['debut']->format('Y-m-d H:i:s'), $p['fin']->format('Y-m-d H:i:s')]);
        }

        return response()->json($q->paginate(50));
    }

    /**
     * Corrige une entrée ou une détérioration. Le stock et le prix de revient moyen
     * de tous les mouvements suivants sont recalculés.
     */
    public function corriger(Request $request, MouvementStock $mouvement, StockService $stock): JsonResponse
    {
        $estEntree = $mouvement->type === MouvementStock::TYPE_ENTREE;
        $estDeterioration = $mouvement->type === MouvementStock::TYPE_DETERIORATION;

        $d = $request->validate([
            'quantite' => 'required|numeric|gt:0',
            'unite_nom' => 'required|string|max:50',
            'facteur' => 'required|numeric|gt:0',
            'cout_par_unite' => [Rule::requiredIf($estEntree), 'nullable', 'numeric', 'gt:0'],
            'motif' => [Rule::requiredIf($estDeterioration), 'nullable', 'string', 'in:Cassé,Périmé,Mouillé / humide,Perdu / volé,Autre'],
            'note' => 'nullable|string|max:255',
        ]);

        $corrige = $stock->corrigerParUnite($this->boutiquier($request), $mouvement, $d);

        return response()->json([
            'mouvement' => $corrige,
            'produit' => $corrige->produit()->first(),
        ]);
    }
}
