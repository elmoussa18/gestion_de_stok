<?php

namespace App\Models;

use App\Models\Concerns\AppartientALaBoutique;
use App\Models\Concerns\Immuable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Trace de chaque correction d'un mouvement de stock (ancienne et nouvelle valeur). */
class RevisionMouvement extends Model
{
    use AppartientALaBoutique, Immuable;

    public const UPDATED_AT = null;

    protected $table = 'revisions_mouvement';

    protected $fillable = [
        'mouvement_stock_id', 'boutiquier_id', 'anciennes_valeurs', 'nouvelles_valeurs',
    ];

    protected function casts(): array
    {
        return [
            'anciennes_valeurs' => 'array',
            'nouvelles_valeurs' => 'array',
        ];
    }

    public function mouvementStock(): BelongsTo
    {
        return $this->belongsTo(MouvementStock::class);
    }

    public function boutiquier(): BelongsTo
    {
        return $this->belongsTo(Boutiquier::class);
    }
}
