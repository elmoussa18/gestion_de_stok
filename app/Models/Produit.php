<?php

namespace App\Models;

use App\Models\Concerns\APhoto;
use App\Models\Concerns\AppartientALaBoutique;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Produit extends Model
{
    use HasUuids, SoftDeletes, AppartientALaBoutique, APhoto;

    public const UNITES_BASE = ['kg', 'L', 'piece', 'm', 'm2'];

    protected $table = 'produits';

    /**
     * stock_base et cout_moyen ne sont PAS modifiables en masse :
     * seul StockService les met à jour (via les mouvements de stock).
     */
    protected $fillable = [
        'id', 'categorie_id', 'nom', 'unite_base', 'prix_base',
        'seuil_alerte', 'unite_defaut_id', 'photo_chemin', 'est_actif',
    ];

    protected function casts(): array
    {
        return [
            'prix_base' => 'decimal:4',
            'stock_base' => 'decimal:3',
            'cout_moyen' => 'decimal:4',
            'seuil_alerte' => 'decimal:3',
            'est_actif' => 'boolean',
            'version_serveur' => 'integer',
        ];
    }

    public function categorie(): BelongsTo
    {
        return $this->belongsTo(Categorie::class);
    }

    public function unites(): HasMany
    {
        return $this->hasMany(UniteVente::class)->orderBy('ordre');
    }

    public function uniteDefaut(): BelongsTo
    {
        return $this->belongsTo(UniteVente::class, 'unite_defaut_id');
    }

    public function mouvements(): HasMany
    {
        return $this->hasMany(MouvementStock::class);
    }

    public function lignesVente(): HasMany
    {
        return $this->hasMany(LigneVente::class);
    }

    public function scopeActifs($query)
    {
        return $query->where('est_actif', true);
    }

    /** Produits à réapprovisionner (alerte configurée et stock sous le seuil). */
    public function scopeEnAlerte($query)
    {
        return $query->where('seuil_alerte', '>', 0)
            ->whereColumn('stock_base', '<=', 'seuil_alerte');
    }

    public function estEnRupture(): bool
    {
        return (float) $this->stock_base <= 0.0;
    }

    public function estEnAlerte(): bool
    {
        return (float) $this->seuil_alerte > 0
            && (float) $this->stock_base <= (float) $this->seuil_alerte;
    }

    /** Plus grand conditionnement (sac, carton, rouleau...) s'il existe. */
    public function conditionnement(): ?UniteVente
    {
        return $this->unites
            ->filter(fn (UniteVente $u) => (float) $u->facteur > 1)
            ->sortByDesc(fn (UniteVente $u) => (float) $u->facteur)
            ->first();
    }
}
