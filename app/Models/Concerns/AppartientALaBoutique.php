<?php

namespace App\Models\Concerns;

use App\Models\Boutique;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Isolation des données par boutique.
 *
 * - Quand un boutiquier est authentifié : toutes les requêtes sont filtrées
 *   sur SA boutique, et boutique_id est imposé à la création (jamais lu depuis la requête).
 * - Hors contexte boutiquier (administrateur, job, commande, seeder) : aucun filtre.
 *   Dans ces contextes, utiliser pourBoutique($id) et renseigner boutique_id explicitement.
 */
trait AppartientALaBoutique
{
    public static function bootAppartientALaBoutique(): void
    {
        static::addGlobalScope('boutique', function (Builder $query) {
            $boutiquier = auth('boutiquier')->user();

            if ($boutiquier) {
                $query->where($query->getModel()->getTable() . '.boutique_id', $boutiquier->boutique_id);
            }
        });

        static::creating(function (Model $model) {
            $boutiquier = auth('boutiquier')->user();

            if ($boutiquier) {
                $model->boutique_id = $boutiquier->boutique_id;
            }
        });
    }

    public function boutique(): BelongsTo
    {
        return $this->belongsTo(Boutique::class);
    }

    /** Requête explicite sur une boutique, sans dépendre de l'utilisateur connecté (jobs, admin). */
    public static function pourBoutique(string $boutiqueId): Builder
    {
        return static::withoutGlobalScope('boutique')
            ->where((new static())->getTable() . '.boutique_id', $boutiqueId);
    }
}
