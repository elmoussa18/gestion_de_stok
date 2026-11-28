<?php

namespace App\Http\Controllers\Boutiquier;

use App\Http\Controllers\Controller;
use App\Services\StatistiqueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Paramètres : ?du=YYYY-MM-DD&au=YYYY-MM-DD (défaut : 7 derniers jours, fuseau de la boutique). */
class StatistiqueController extends Controller
{
    public function __construct(private StatistiqueService $stats)
    {
    }

    public function resume(Request $request): JsonResponse
    {
        return response()->json($this->stats->resume($this->boutique($request), $this->periode($request)));
    }

    public function parJour(Request $request): JsonResponse
    {
        return response()->json($this->stats->parJour($this->boutique($request), $this->periode($request)));
    }

    public function meilleursProduits(Request $request): JsonResponse
    {
        $limite = min(max((int) $request->query('limite', 5), 1), 50);

        return response()->json($this->stats->meilleursProduits($this->boutique($request), $this->periode($request), $limite));
    }

    public function parCategorie(Request $request): JsonResponse
    {
        return response()->json($this->stats->parCategorie($this->boutique($request), $this->periode($request)));
    }

    public function etatStock(Request $request): JsonResponse
    {
        return response()->json($this->stats->etatStock($this->boutique($request)));
    }

    private function periode(Request $request): array
    {
        $request->validate([
            'du' => 'nullable|date_format:Y-m-d',
            'au' => 'nullable|date_format:Y-m-d',
        ]);

        return $this->stats->periode($this->boutique($request), $request->query('du'), $request->query('au'));
    }
}
