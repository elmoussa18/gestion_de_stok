<?php

namespace App\Models;

use App\Models\Concerns\AppartientALaBoutique;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Source de vérité du stock : produits.stock_base n'est qu'un cache.
 * Toute variation de stock passe par StockService (transaction + verrou sur le produit).
 */
class MouvementStock extends Model
{
    use HasUuids, AppartientALaBoutique;

    public const TYPE_ENTREE = 'entree';
    public const TYPE_INVENTAIRE = 'inventaire';
    public const TYPE_DETERIORATION = 'deterioration';
    public const TYPE_VENTE = 'vente';
    public const TYPE_RETOUR = 'retour';

    protected $table = 'mouvements_stock';

    protected $fillable = [
        'id', 'produit_id', 'boutiquier_id', 'type', 'delta', 'avant', 'apres',
        'libelle', 'note', 'cout_unitaire', 'cout_moyen_avant', 'cout_moyen_apres',
        'est_corrige', 'valeur_origine', 'occurred_at', 'recu_at',
    ];

    protected function casts(): array
    {
        return [
            'delta' => 'decimal:3',
            'avant' => 'decimal:3',
            'apres' => 'decimal:3',
            'cout_unitaire' => 'decimal:4',
            'cout_moyen_avant' => 'decimal:4',
            'cout_moyen_apres' => 'decimal:4',
            'est_corrige' => 'boolean',
            'occurred_at' => 'datetime',
            'recu_at' => 'datetime',
            'version_serveur' => 'integer',
        ];
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class);
    }

    public function boutiquier(): BelongsTo
    {
        return $this->belongsTo(Boutiquier::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(RevisionMouvement::class);
    }

    /** Seules les entrées et les détériorations se corrigent ; une vente ou un retour s'annule par l'inverse. */
    public function estCorrigeable(): bool
    {
        return in_array($this->type, [self::TYPE_ENTREE, self::TYPE_DETERIORATION], true);
    }
}
