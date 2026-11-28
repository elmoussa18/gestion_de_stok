<?php

namespace App\Services;

use App\Exceptions\ErreurMetier;
use App\Models\Abonnement;
use App\Models\Administrateur;
use App\Models\Boutique;
use App\Models\Plan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AbonnementService
{
    /** Nouvel abonnement d'un an (fin_at = lendemain du dernier jour couvert). */
    public function souscrire(Boutique $boutique, Plan $plan, Administrateur $admin, ?Carbon $debut = null, ?Abonnement $renouvelle = null): Abonnement
    {
        return DB::transaction(function () use ($boutique, $plan, $admin, $debut, $renouvelle) {
            $debut = ($debut ?? today())->copy()->startOfDay();
            $fin = $debut->copy()->addYear();

            $chevauche = Abonnement::query()
                ->where('boutique_id', $boutique->id)
                ->actif()
                ->whereDate('debut_at', '<', $fin)
                ->whereDate('fin_at', '>', $debut)
                ->exists();

            if ($chevauche) {
                throw new ErreurMetier('ABONNEMENT_CHEVAUCHE', 'Cette boutique a déjà un abonnement actif sur cette période.');
            }

            return Abonnement::create([
                'boutique_id' => $boutique->id,
                'plan_id' => $plan->id,
                'debut_at' => $debut,
                'fin_at' => $fin,
                'statut' => Abonnement::STATUT_ACTIF,
                'prix_applique' => $plan->prix_annuel, // tarif figé
                'renouvelle_de_id' => $renouvelle?->id,
                'cree_par' => $admin->id,
            ]);
        });
    }

    /** Renouvelle à la suite de l'abonnement précédent (ou à partir d'aujourd'hui s'il est déjà terminé). */
    public function renouveler(Abonnement $precedent, Administrateur $admin, ?Plan $plan = null): Abonnement
    {
        $debut = $precedent->fin_at->gt(today()) ? $precedent->fin_at : today();

        return $this->souscrire(
            $precedent->boutique,
            $plan ?? $precedent->plan,
            $admin,
            $debut,
            $precedent,
        );
    }

    public function annuler(Abonnement $abonnement, string $motif): Abonnement
    {
        $abonnement->forceFill([
            'statut' => Abonnement::STATUT_ANNULE,
            'annule_at' => now(),
            'motif_annulation' => $motif,
        ])->save();

        return $abonnement;
    }

    /** À planifier chaque jour : passe en « expire » les abonnements dont la grâce est terminée. */
    public function expirerEchus(): int
    {
        $n = 0;

        Abonnement::query()
            ->actif()
            ->whereDate('fin_at', '<=', today())
            ->with('plan')
            ->each(function (Abonnement $a) use (&$n) {
                if (today()->gte($a->finAvecGrace())) {
                    $a->forceFill(['statut' => Abonnement::STATUT_EXPIRE])->save();
                    $n++;
                }
            });

        return $n;
    }
}
