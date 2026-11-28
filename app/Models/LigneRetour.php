<?php

namespace App\Models;

use App\Models\Concerns\AppartientALaBoutique;
use App\Models\Concerns\Immuable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LigneRetour extends Model
{
    use HasUuids, AppartientALaBoutique, Immuable;

    protected $table = 'lignes_retour';

    protected $fillable = [
        'id', 'retour_id', 'ligne_vente_id', 'produit_id', 'quantite', 'quantite_base',
        'prix_unitaire', 'montant', 'cout_unitaire', 'remis_en_stock', 'mouvement_stock_id',
    ];

    protected function casts(): array
    {
        return [
            'quantite' => 'decimal:3',
            'quantite_base' => 'decimal:3',
            'prix_unitaire' => 'decimal:4',
            'montant' => 'decimal:2',
            'cout_unitaire' => 'decimal:4',
            'remis_en_stock' => 'boolean',
            'version_serveur' => 'integer',
        ];
    }

    public function retour(): BelongsTo
    {
        return $this->belongsTo(Retour::class);
    }

    public function ligneVente(): BelongsTo
    {
        return $this->belongsTo(LigneVente::class);
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class);
    }

    /** Renseigné uniquement si l'article est retourné en stock. */
    public function mouvementStock(): BelongsTo
    {
        return $this->belongsTo(MouvementStock::class);
    }
}
