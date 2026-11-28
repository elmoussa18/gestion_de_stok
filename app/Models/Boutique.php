<?php

namespace App\Models;

use App\Models\Concerns\APhoto;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class Boutique extends Model
{
    use HasUuids, SoftDeletes, APhoto;

    public const STATUT_EN_ATTENTE = 'en_attente';
    public const STATUT_ACTIVE = 'active';
    public const STATUT_SUSPENDUE = 'suspendue';

    protected $table = 'boutiques';

    protected $fillable = [
        'nom', 'slug', 'gerant', 'telephone', 'adresse', 'photo_chemin',
        'fuseau_horaire', 'delai_retour_jours', 'statut', 'cree_par',
    ];

    protected function casts(): array
    {
        return [
            'delai_retour_jours' => 'integer',
            'suspendue_at' => 'datetime',
            'activee_at' => 'datetime',
        ];
    }

    // ───── Relations plateforme

    public function createur(): BelongsTo
    {
        return $this->belongsTo(Administrateur::class, 'cree_par');
    }

    public function boutiquiers(): HasMany
    {
        return $this->hasMany(Boutiquier::class);
    }

    public function abonnements(): HasMany
    {
        return $this->hasMany(Abonnement::class);
    }

    /** Abonnement actif dont la période a déjà commencé (le plus récent). */
    public function abonnementCourant(): HasOne
    {
        return $this->hasOne(Abonnement::class)->ofMany(
            ['debut_at' => 'max'],
            fn ($q) => $q->where('statut', Abonnement::STATUT_ACTIF)->whereDate('debut_at', '<=', today())
        );
    }

    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class);
    }

    // ───── Relations espace boutiquier

    public function categories(): HasMany
    {
        return $this->hasMany(Categorie::class);
    }

    public function produits(): HasMany
    {
        return $this->hasMany(Produit::class);
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    public function ventes(): HasMany
    {
        return $this->hasMany(Vente::class);
    }

    // ───── Métier

    public function scopeActive($query)
    {
        return $query->where('statut', self::STATUT_ACTIVE);
    }

    public function estActive(): bool
    {
        return $this->statut === self::STATUT_ACTIVE;
    }

    /** Abonnement en cours, période de grâce comprise. */
    public function abonnementEstValide(): bool
    {
        $abonnement = $this->abonnementCourant;

        return $abonnement !== null && $abonnement->estValide();
    }

    public function peutOperer(): bool
    {
        return $this->estActive() && $this->abonnementEstValide();
    }

    /**
     * Suspend la boutique et déconnecte tous ses boutiquiers.
     * Le statut propre de chaque compte n'est PAS modifié : à la réactivation,
     * seuls les comptes qui étaient actifs reprennent.
     */
    public function suspendre(string $motif): void
    {
        DB::transaction(function () use ($motif) {
            $this->update([
                'statut' => self::STATUT_SUSPENDUE,
                'motif_suspension' => $motif,
                'suspendue_at' => now(),
            ]);

            PersonalAccessToken::query()
                ->where('tokenable_type', (new Boutiquier())->getMorphClass())
                ->whereIn('tokenable_id', $this->boutiquiers()->withTrashed()->pluck('id'))
                ->delete();
        });
    }

    public function activer(): void
    {
        $this->update([
            'statut' => self::STATUT_ACTIVE,
            'motif_suspension' => null,
            'suspendue_at' => null,
            'activee_at' => $this->activee_at ?? now(),
        ]);
    }
}
