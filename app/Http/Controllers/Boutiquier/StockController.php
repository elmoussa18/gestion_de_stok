<?php

namespace App\Http\Controllers\Boutiquier;

use App\Http\Controllers\Controller;
use App\Models\Produit;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockController extends Controller
{
    public function __construct(private StockService $stock)
    {
    }

    /** Réception de marchandise (met à jour le prix de revient moyen). */
    public function entree(Request $request, Produit $produit): JsonResponse
    {
        $d = $request->validate(StockService::REGLES_ENTREE);

        $mouvement = $this->stock->entreeParUnite($this->boutiquier($request), $produit->id, $d);

        return response()->json($this->reponse($mouvement, $produit), 201);
    }

    /** Matériel détérioré : retiré du stock, avec motif. */
    public function deterioration(Request $request, Produit $produit): JsonResponse
    {
        $d = $request->validate(StockService::REGLES_DETERIORATION);

        $mouvement = $this->stock->deteriorationParUnite($this->boutiquier($request), $produit->id, $d);

        return response()->json($this->reponse($mouvement, $produit), 201);
    }

    /** Inventaire : le stock devient exactement la quantité comptée (en unité de base). */
    public function inventaire(Request $request, Produit $produit): JsonResponse
    {
        $d = $request->validate([
            'id' => 'sometimes|uuid',
            'nouveau_stock' => 'required|numeric|min:0',
            'note' => 'nullable|string|max:255',
            'occurred_at' => 'nullable|date',
        ]);

        $mouvement = $this->stock->inventaire($produit->id, (float) $d['nouveau_stock'], [
            'id' => $d['id'] ?? null,
            'boutiquier_id' => $this->boutiquier($request)->id,
            'libelle' => 'Inventaire',
            'note' => $d['note'] ?? 'Comptage physique',
            'occurred_at' => $d['occurred_at'] ?? null,
        ]);

        return response()->json($this->reponse($mouvement, $produit), 201);
    }

    private function reponse($mouvement, Produit $produit): array
    {
        return [
            'mouvement' => $mouvement,
            'produit' => $produit->fresh(['unites']),
        ];
    }
}
