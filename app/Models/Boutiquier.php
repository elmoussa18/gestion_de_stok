<?php

namespace App\Models;

use App\Models\Concerns\APhoto;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Boutiquier extends Authenticatable
{
    use HasApiTokens, HasUuids, SoftDeletes, APhoto;

    public const STATUT_ACTIF = 'actif';
    public const STATUT_SUSPENDU = 'suspendu';

    protected $table = 'boutiquiers';

    protected $fillable = [
        'boutique_id', 'nom', 'telephone', 'email', 'mot_de_passe',
        'photo_chemin', 'statut', 'doit_changer_mot_de_passe',
    ];

    protected $hidden = ['mot_de_passe'];

    protected function casts(): array
    {
        return [
            'mot_de_passe' => 'hashed',
            'doit_changer_mot_de_passe' => 'boolean',
            'suspendu_at' => 'datetime',
            'derniere_connexion_at' => 'datetime',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'mot_de_passe';
    }

    // ───── Relations

    public function boutique(): BelongsTo
    {
        return $this->belongsTo(Boutique::class);
    }

    public function suspenduPar(): BelongsTo
    {
        return $this->belongsTo(Administrateur::class, 'suspendu_par');
    }

    public function ventes(): HasMany
    {
        return $this->hasMany(Vente::class);
    }

    public function mouvementsStock(): HasMany
    {
        return $this->hasMany(MouvementStock::class);
    }

    public function journal(): MorphMany
    {
        return $this->morphMany(JournalAudit::class, 'acteur');
    }

    // ───── Métier

    public function estActif(): bool
    {
        return $this->statut === self::STATUT_ACTIF;
    }

    public function suspendre(string $motif, Administrateur $par): void
    {
        $this->forceFill([
            'statut' => self::STATUT_SUSPENDU,
            'motif_suspension' => $motif,
            'suspendu_at' => now(),
            'suspendu_par' => $par->getKey(),
        ])->save();

        $this->tokens()->delete(); // déconnexion immédiate
    }

    public function reactiver(): void
    {
        $this->forceFill([
            'statut' => self::STATUT_ACTIF,
            'motif_suspension' => null,
            'suspendu_at' => null,
            'suspendu_par' => null,
        ])->save();
    }

    public function enregistrerConnexion(): void
    {
        $this->forceFill(['derniere_connexion_at' => now()])->save();
    }

    /**
     * Code d'erreur si l'accès est bloqué, null si tout est en règle.
     * Utilisé par la connexion et par les middlewares (même ordre de vérification).
     */
    public function codeBlocage(): ?string
    {
        if (! $this->estActif()) {
            return 'COMPTE_SUSPENDU';
        }

        $boutique = $this->boutique;

        if ($boutique->statut === Boutique::STATUT_EN_ATTENTE) {
            return 'BOUTIQUE_EN_ATTENTE';
        }

        if (! $boutique->estActive()) {
            return 'BOUTIQUE_SUSPENDUE';
        }

        if (! $boutique->abonnementEstValide()) {
            return 'ABONNEMENT_EXPIRE';
        }

        return null;
    }
}
