<?php

namespace App\Models;

use App\Models\Concerns\AppartientALaBoutique;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Categorie extends Model
{
    use HasUuids, SoftDeletes, AppartientALaBoutique;

    protected $table = 'categories';

    protected $fillable = ['id', 'nom', 'ordre'];

    protected function casts(): array
    {
        return [
            'ordre' => 'integer',
            'version_serveur' => 'integer',
        ];
    }

    public function produits(): HasMany
    {
        return $this->hasMany(Produit::class);
    }
}
