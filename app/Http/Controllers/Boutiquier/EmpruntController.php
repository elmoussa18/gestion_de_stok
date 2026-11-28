<?php

namespace App\Http\Controllers\Boutiquier;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Vente;
use App\Services\EmpruntService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class EmpruntController extends Controller
{
    public function __construct(private EmpruntService $service)
    {
    }

    /**
     * Emprunts groupés par client.
     * ?statut=open|paid|all (défaut open)  ?mois=YYYY-MM (mois civil, fuseau de la boutique)
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'statut' => 'nullable|in:open,paid,all',
            'mois' => 'nullable|date_format:Y-m',
        ]);

        $statut = $request->query('statut', 'open');
        $tz = $this->boutique($request)->fuseau_horaire ?: 'Africa/Dakar';

        $q = Vente::query()
            ->validee()
            ->where('est_emprunt', true)
            ->with(['lignes:id,vente_id,produit_nom,unite_nom,quantite', 'versements'])
            ->orderByDesc('vendu_at');

        if ($statut === 'open') {
            $q->whereRaw('total - total_retourne - montant_verse > 0');
        } elseif ($statut === 'paid') {
            $q->whereRaw('total - total_retourne - montant_verse <= 0');
        }

        if ($mois = $request->query('mois')) {
            $debut = Carbon::createFromFormat('Y-m', $mois, $tz)->startOfMonth();
            $fin = $debut->copy()->endOfMonth();
            $q->whereBetween('vendu_at', [
                $debut->copy()->utc()->format('Y-m-d H:i:s'),
                $fin->copy()->utc()->format('Y-m-d H:i:s'),
            ]);
        }

        $clients = $q->get()
            ->groupBy(fn (Vente $v) => $v->client_id ?? 'nom:' . mb_strtolower($v->client_nom))
            ->map(fn ($ventes) => [
                'client_id' => $ventes->first()->client_id,
                'client_nom' => $ventes->first()->client_nom,
                'dette' => round((float) $ventes->sum('dette'), 2),
                'nb_emprunts' => $ventes->count(),
                'emprunts' => $ventes->values(),
            ])
            ->sortByDesc('dette')
            ->values();

        return response()->json([
            'total_a_recevoir' => round((float) $clients->sum('dette'), 2),
            'nb_clients_debiteurs' => $clients->where('dette', '>', 0)->count(),
            'clients' => $clients,
        ]);
    }

    /** Versement sur un emprunt précis. */
    public function verser(Request $request, Vente $vente): JsonResponse
    {
        $d = $request->validate(EmpruntService::REGLES);

        $r = $this->service->verser($this->boutiquier($request), $vente->id, (float) $d['montant'], $d['mode'], [
            'id' => $d['id'] ?? null,
            'verse_at' => $d['verse_at'] ?? null,
        ]);

        return response()->json([
            'versement' => $r['versement'],
            'applique' => $r['applique'],
            'dette' => $r['vente']?->dette,
        ], 201);
    }

    /** Versement réparti sur les emprunts d'un client, du plus ancien au plus récent. */
    public function verserClient(Request $request, Client $client): JsonResponse
    {
        $d = $request->validate([
            'montant' => 'required|numeric|gt:0',
            'mode' => 'required|in:especes,mobile',
        ]);

        $r = $this->service->verserClient($this->boutiquier($request), $client, (float) $d['montant'], $d['mode']);

        return response()->json($r + ['dette_restante' => $client->dette()], 201);
    }
}
