<?php

namespace App\Models;

use App\Models\Concerns\AppartientALaBoutique;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Client extends Model
{
    use HasUuids, SoftDeletes, AppartientALaBoutique;

    protected $table = 'clients';

    protected $fillable = ['id', 'nom', 'telephone'];

    protected function casts(): array
    {
        return ['version_serveur' => 'integer'];
    }

    public function ventes(): HasMany
    {
        return $this->hasMany(Vente::class);
    }

    /** Total des emprunts encore dus par ce client. */
    public function dette(): float
    {
        return (float) $this->ventes()
            ->where('est_emprunt', true)
            ->where('statut', Vente::STATUT_VALIDEE)
            ->value(DB::raw('COALESCE(SUM(GREATEST(total - total_retourne - montant_verse, 0)), 0)'));
    }
}
