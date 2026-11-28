<?php

namespace App\Models;

use App\Models\Concerns\AppartientALaBoutique;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class UniteVente extends Model
{
    use HasUuids, SoftDeletes, AppartientALaBoutique;

    protected $table = 'unites_vente';

    protected $fillable = [
        'id', 'produit_id', 'nom', 'facteur', 'prix', 'pas', 'quantite_defaut', 'ordre',
    ];

    protected function casts(): array
    {
        return [
            'facteur' => 'decimal:6',
            'prix' => 'decimal:4',
            'pas' => 'decimal:3',
            'quantite_defaut' => 'decimal:3',
            'ordre' => 'integer',
            'version_serveur' => 'integer',
        ];
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class);
    }

    /** Sac, carton, rouleau... (contient plus d'une unité de base). */
    public function estConditionnement(): bool
    {
        return (float) $this->facteur > 1;
    }
}
