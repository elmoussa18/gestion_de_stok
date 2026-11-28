<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * fin_at est EXCLUSIVE (lendemain du dernier jour couvert).
 * Un abonnement du 2026-01-01 au 2027-01-01 couvre jusqu'au 2026-12-31 inclus.
 * Un renouvellement commence à la fin_at du précédent.
 */
class Abonnement extends Model
{
    use HasUuids;

    public const STATUT_ACTIF = 'actif';
    public const STATUT_EXPIRE = 'expire';
    public const STATUT_ANNULE = 'annule';

    protected $table = 'abonnements';

    protected $fillable = [
        'boutique_id', 'plan_id', 'debut_at', 'fin_at', 'statut',
        'prix_applique', 'renouvelle_de_id', 'cree_par',
    ];

    protected function casts(): array
    {
        return [
            'debut_at' => 'date',
            'fin_at' => 'date',
            'prix_applique' => 'decimal:2',
            'annule_at' => 'datetime',
        ];
    }

    public function boutique(): BelongsTo
    {
        return $this->belongsTo(Boutique::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function renouvelleDe(): BelongsTo
    {
        return $this->belongsTo(self::class, 'renouvelle_de_id');
    }

    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class);
    }

    public function createur(): BelongsTo
    {
        return $this->belongsTo(Administrateur::class, 'cree_par');
    }

    public function scopeActif($query)
    {
        return $query->where('statut', self::STATUT_ACTIF);
    }

    /** Abonnements actifs qui se terminent dans les $jours prochains jours (rappels). */
    public function scopeExpireDans($query, int $jours)
    {
        return $query->actif()
            ->whereDate('fin_at', '>', today())
            ->whereDate('fin_at', '<=', today()->addDays($jours));
    }

    public function finAvecGrace(): Carbon
    {
        return $this->fin_at->copy()->addDays($this->plan?->jours_grace ?? 0);
    }

    /** Valide aujourd'hui, période de grâce comprise. */
    public function estValide(): bool
    {
        return $this->statut === self::STATUT_ACTIF
            && today()->gte($this->debut_at)
            && today()->lt($this->finAvecGrace());
    }

    /** Terminé mais encore dans la période de grâce (lecture seule conseillée). */
    public function estEnGrace(): bool
    {
        return $this->statut === self::STATUT_ACTIF
            && today()->gte($this->fin_at)
            && today()->lt($this->finAvecGrace());
    }

    public function joursRestants(): int
    {
        return max(0, (int) today()->diffInDays($this->fin_at, false));
    }
}
