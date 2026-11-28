<?php

namespace App\Models;

use App\Models\Concerns\AppartientALaBoutique;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Journal d'idempotence : l'id est l'UUID de l'opération envoyée par l'app.
 * Si l'app rejoue une opération, on renvoie `reponse` sans la retraiter.
 */
class OperationSync extends Model
{
    use HasUuids, AppartientALaBoutique;

    public const STATUT_APPLIQUEE = 'appliquee';
    public const STATUT_DEJA_RECUE = 'deja_recue';
    public const STATUT_REJETEE = 'rejetee';

    public $timestamps = false;

    protected $table = 'operations_sync';

    protected $fillable = [
        'id', 'boutiquier_id', 'appareil', 'type', 'statut', 'code_erreur',
        'reponse', 'occurred_at', 'recu_at',
    ];

    protected function casts(): array
    {
        return [
            'reponse' => 'array',
            'occurred_at' => 'datetime',
            'recu_at' => 'datetime',
        ];
    }

    public function boutiquier(): BelongsTo
    {
        return $this->belongsTo(Boutiquier::class);
    }
}
