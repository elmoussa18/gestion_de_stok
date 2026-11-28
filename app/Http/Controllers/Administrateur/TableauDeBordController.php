<?php

namespace App\Http\Controllers\Administrateur;

use App\Http\Controllers\Controller;
use App\Models\Abonnement;
use App\Models\Boutique;
use App\Models\Boutiquier;
use App\Models\Paiement;
use App\Models\Vente;
use Illuminate\Http\JsonResponse;

class TableauDeBordController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $parStatut = Boutique::query()
            ->selectRaw('statut, COUNT(*) as n')
            ->groupBy('statut')
            ->pluck('n', 'statut');

        // Boutiques actives sans abonnement couvrant aujourd'hui
        $sansAbonnement = Boutique::active()
            ->whereDoesntHave('abonnements', fn ($q) => $q->actif()
                ->whereDate('debut_at', '<=', today())
                ->whereDate('fin_at', '>', today()))
            ->count();

        $debutMois = now()->startOfMonth();
        $debutAnnee = now()->startOfYear();

        return response()->json([
            'boutiques' => [
                'total' => (int) $parStatut->sum(),
                'actives' => (int) ($parStatut[Boutique::STATUT_ACTIVE] ?? 0),
                'en_attente' => (int) ($parStatut[Boutique::STATUT_EN_ATTENTE] ?? 0),
                'suspendues' => (int) ($parStatut[Boutique::STATUT_SUSPENDUE] ?? 0),
                'actives_sans_abonnement' => $sansAbonnement,
            ],
            'boutiquiers' => [
                'total' => Boutiquier::count(),
                'suspendus' => Boutiquier::where('statut', Boutiquier::STATUT_SUSPENDU)->count(),
            ],
            'revenus' => [
                'mois' => (float) Paiement::where('paye_at', '>=', $debutMois)->sum('montant'),
                'annee' => (float) Paiement::where('paye_at', '>=', $debutAnnee)->sum('montant'),
                'inscriptions_annee' => (float) Paiement::where('type', Paiement::TYPE_INSCRIPTION)
                    ->where('paye_at', '>=', $debutAnnee)->sum('montant'),
                'abonnements_annee' => (float) Paiement::where('type', Paiement::TYPE_ABONNEMENT)
                    ->where('paye_at', '>=', $debutAnnee)->sum('montant'),
            ],
            'echeances_proches' => Abonnement::query()
                ->expireDans(30)
                ->with('boutique:id,nom,gerant,telephone')
                ->orderBy('fin_at')
                ->limit(20)
                ->get(),
            'ventes_a_verifier' => Vente::where('a_verifier', true)->count(),
        ]);
    }
}
