<?php

namespace App\Models;

use App\Models\Concerns\AppartientALaBoutique;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * L'id est généré par l'application mobile : il sert de clé d'idempotence.
 *
 * montant_verse est CUMULATIF (acompte + tous les versements ultérieurs).
 * La dette n'est pas stockée, elle se calcule :
 *     dette = max(0, total - total_retourne - montant_verse)   (emprunt non annulé)
 */
class Vente extends Model
{
    use HasUuids, AppartientALaBoutique;

    public const STATUT_VALIDEE = 'validee';
    public const STATUT_ANNULEE = 'annulee';

    protected $table = 'ventes';

    protected $appends = ['dette'];

    protected $fillable = [
        'id', 'boutiquier_id', 'client_id', 'client_nom', 'mode_paiement', 'total',
        'est_emprunt', 'montant_verse', 'total_retourne', 'statut', 'a_verifier',
        'motif_verification', 'annulee_at', 'annulee_par', 'motif_annulation',
        'vendu_at', 'recu_at',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'montant_verse' => 'decimal:2',
            'total_retourne' => 'decimal:2',
            'est_emprunt' => 'boolean',
            'a_verifier' => 'boolean',
            'annulee_at' => 'datetime',
            'vendu_at' => 'datetime',
            'recu_at' => 'datetime',
            'version_serveur' => 'integer',
        ];
    }

    // ───── Relations

    public function boutiquier(): BelongsTo
    {
        return $this->belongsTo(Boutiquier::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function annuleePar(): BelongsTo
    {
        return $this->belongsTo(Boutiquier::class, 'annulee_par');
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(LigneVente::class);
    }

    public function versements(): HasMany
    {
        return $this->hasMany(Versement::class);
    }

    public function retours(): HasMany
    {
        return $this->hasMany(Retour::class);
    }

    // ───── Calculs

    protected function dette(): Attribute
    {
        return Attribute::get(function () {
            if (! $this->est_emprunt || $this->statut === self::STATUT_ANNULEE) {
                return 0.0;
            }

            return max(0.0, round(
                (float) $this->total - (float) $this->total_retourne - (float) $this->montant_verse,
                2
            ));
        });
    }

    public function estAnnulee(): bool
    {
        return $this->statut === self::STATUT_ANNULEE;
    }

    /** Chiffre d'affaires net des retours. */
    public function totalNet(): float
    {
        return $this->estAnnulee() ? 0.0 : round((float) $this->total - (float) $this->total_retourne, 2);
    }

    // ───── Scopes

    public function scopeValidee($query)
    {
        return $query->where('statut', self::STATUT_VALIDEE);
    }

    public function scopeAVerifier($query)
    {
        return $query->where('a_verifier', true);
    }

    /** Emprunts qui ne sont pas encore soldés. */
    public function scopeEmpruntsOuverts($query)
    {
        return $query->validee()
            ->where('est_emprunt', true)
            ->whereRaw('total - total_retourne - montant_verse > 0');
    }
}
