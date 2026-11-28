<?php

namespace App\Models;

use App\Models\Concerns\AppartientALaBoutique;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LigneVente extends Model
{
    use HasUuids, AppartientALaBoutique;

    protected $table = 'lignes_vente';

    protected $fillable = [
        'id', 'vente_id', 'produit_id', 'produit_nom', 'unite_nom', 'facteur',
        'quantite', 'quantite_base', 'prix_normal', 'prix_unitaire', 'total_ligne',
        'cout_unitaire', 'quantite_retournee', 'mouvement_stock_id',
    ];

    protected function casts(): array
    {
        return [
            'facteur' => 'decimal:6',
            'quantite' => 'decimal:3',
            'quantite_base' => 'decimal:3',
            'prix_normal' => 'decimal:4',
            'prix_unitaire' => 'decimal:4',
            'total_ligne' => 'decimal:2',
            'cout_unitaire' => 'decimal:4',
            'quantite_retournee' => 'decimal:3',
            'version_serveur' => 'integer',
        ];
    }

    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class);
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class);
    }

    public function mouvementStock(): BelongsTo
    {
        return $this->belongsTo(MouvementStock::class);
    }

    public function lignesRetour(): HasMany
    {
        return $this->hasMany(LigneRetour::class);
    }

    /** Quantité encore retournable (dans l'unité de vente). */
    public function quantiteRestante(): float
    {
        return round((float) $this->quantite - (float) $this->quantite_retournee, 3);
    }

    /** Bénéfice sur la part non retournée (prix de vente − coût figé à la vente). */
    public function benefice(): float
    {
        $quantite = (float) $this->quantite;

        if ($quantite <= 0) {
            return 0.0;
        }

        $part = $this->quantiteRestante() / $quantite;

        return round(
            (float) $this->total_ligne * $part
            - (float) $this->quantite_base * $part * (float) $this->cout_unitaire,
            2
        );
    }
}
