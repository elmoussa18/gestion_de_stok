<?php

namespace App\Models;

use App\Models\Concerns\Immuable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Paiement extends Model
{
    use HasUuids, Immuable;

    public const TYPE_INSCRIPTION = 'inscription';
    public const TYPE_ABONNEMENT = 'abonnement';

    protected $table = 'paiements';

    protected $fillable = [
        'boutique_id', 'abonnement_id', 'type', 'montant', 'mode', 'reference',
        'numero_facture', 'paye_at', 'enregistre_par', 'note',
    ];

    protected function casts(): array
    {
        return [
            'montant' => 'decimal:2',
            'paye_at' => 'datetime',
        ];
    }

    public function boutique(): BelongsTo
    {
        return $this->belongsTo(Boutique::class);
    }

    public function abonnement(): BelongsTo
    {
        return $this->belongsTo(Abonnement::class);
    }

    public function enregistrePar(): BelongsTo
    {
        return $this->belongsTo(Administrateur::class, 'enregistre_par');
    }
}
