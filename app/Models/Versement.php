<?php

namespace App\Models;

use App\Models\Concerns\AppartientALaBoutique;
use App\Models\Concerns\Immuable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Acompte ou remboursement d'emprunt. Jamais modifié. */
class Versement extends Model
{
    use HasUuids, AppartientALaBoutique, Immuable;

    protected $table = 'versements';

    protected $fillable = [
        'id', 'vente_id', 'boutiquier_id', 'montant', 'mode', 'est_acompte', 'verse_at', 'recu_at',
    ];

    protected function casts(): array
    {
        return [
            'montant' => 'decimal:2',
            'est_acompte' => 'boolean',
            'verse_at' => 'datetime',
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
}
