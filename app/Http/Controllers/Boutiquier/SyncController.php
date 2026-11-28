<?php

namespace App\Http\Controllers\Boutiquier;

use App\Http\Controllers\Controller;
use App\Services\SyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SyncController extends Controller
{
    public function __construct(private SyncService $sync)
    {
    }

    /**
     * Santé du serveur (route publique). L'application l'appelle avant de synchroniser :
     * un Wi-Fi sans accès Internet compte comme « connecté » pour le système.
     */
    public function sante(): JsonResponse
    {
        DB::select('select 1');

        return response()->json(['ok' => true, 'serveur_at' => now()->toIso8601String()]);
    }

    /**
     * Envoi des opérations en attente, dans l'ordre. Résultat par opération :
     * appliquee | deja_recue | rejetee (avec code) | erreur (technique : à réessayer).
     */
    public function push(Request $request): JsonResponse
    {
        $data = $request->validate([
            'appareil' => 'nullable|string|max:100',
            'operations' => 'required|array|min:1|max:100',
            'operations.*.id' => 'required|uuid',
            'operations.*.type' => ['required', Rule::in(SyncService::TYPES)],
            'operations.*.occurred_at' => 'nullable|date',
            'operations.*.data' => 'required|array',
        ]);

        $resultats = $this->sync->push($this->boutiquier($request), $data['operations'], $data['appareil'] ?? null);

        return response()->json([
            'resultats' => $resultats,
            'serveur_at' => now()->toIso8601String(),
        ]);
    }

    /** Récupération des changements depuis le curseur (version_serveur). */
    public function pull(Request $request): JsonResponse
    {
        $data = $request->validate([
            'depuis' => 'nullable|integer|min:0',
            'limite' => 'nullable|integer|min:1|max:500',
        ]);

        return response()->json($this->sync->pull(
            $this->boutiquier($request),
            (int) ($data['depuis'] ?? 0),
            (int) ($data['limite'] ?? 200),
        ));
    }
}
