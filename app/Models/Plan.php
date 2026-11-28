<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Plan extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'plans';

    protected $fillable = ['nom', 'frais_inscription', 'prix_annuel', 'jours_grace', 'est_actif'];

    protected function casts(): array
    {
        return [
            'frais_inscription' => 'decimal:2',
            'prix_annuel' => 'decimal:2',
            'jours_grace' => 'integer',
            'est_actif' => 'boolean',
        ];
    }

    public function abonnements(): HasMany
    {
        return $this->hasMany(Abonnement::class);
    }

    public function scopeActifs($query)
    {
        return $query->where('est_actif', true);
    }
}
