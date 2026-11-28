<?php

namespace App\Models;

use App\Models\Concerns\AppartientALaBoutique;
use App\Models\Concerns\Immuable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un retour est un événement : la vente d'origine n'est jamais réécrite.
 * Une annulation est un retour de type "annulation" qui reprend toutes les lignes restantes.
 */
class Retour extends Model
{
    use HasUuids, AppartientALaBoutique, Immuable;

    public const TYPE_PARTIEL = 'partiel';
    public const TYPE_ANNULATION = 'annulation';

    public const MOTIFS = ['defectueux', 'erreur_saisie', 'client_renonce', 'autre'];

    protected $table = 'retours';

    protected $fillable = [
        'id', 'vente_id', 'boutiquier_id', 'type', 'motif', 'note', 'montant_total',
        'montant_deduit_dette', 'montant_rembourse', 'mode_remboursement',
        'retourne_at', 'recu_at',
    ];

    protected function casts(): array
    {
        return [
            'montant_total' => 'decimal:2',
            'montant_deduit_dette' => 'decimal:2',
            'montant_rembourse' => 'decimal:2',
            'retourne_at' => 'datetime',
            'recu_at' => 'datetime',
            'version_serveur' => 'integer',
        ];
    }

    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class);
    }

    public function boutiquier(): BelongsTo
    {
        return $this->belongsTo(Boutiquier::class);
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(LigneRetour::class);
    }

    public function estAnnulation(): bool
    {
        return $this->type === self::TYPE_ANNULATION;
    }
}
