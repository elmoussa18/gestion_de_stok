<?php

namespace App\Models;

use App\Models\Concerns\APhoto;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Administrateur extends Authenticatable
{
    use HasApiTokens, HasUuids, SoftDeletes, APhoto;

    public const STATUT_ACTIF = 'actif';
    public const STATUT_DESACTIVE = 'desactive';

    protected $table = 'administrateurs';

    protected $fillable = [
        'nom', 'email', 'telephone', 'mot_de_passe', 'photo_chemin', 'statut',
    ];

    protected $hidden = ['mot_de_passe'];

    protected function casts(): array
    {
        return [
            'mot_de_passe' => 'hashed',
            'derniere_connexion_at' => 'datetime',
        ];
    }

    /** La colonne du mot de passe ne s'appelle pas "password". */
    public function getAuthPasswordName(): string
    {
        return 'mot_de_passe';
    }

    public function journal(): MorphMany
    {
        return $this->morphMany(JournalAudit::class, 'acteur');
    }

    public function estActif(): bool
    {
        return $this->statut === self::STATUT_ACTIF;
    }

    public function desactiver(): void
    {
        $this->update(['statut' => self::STATUT_DESACTIVE]);
        $this->tokens()->delete();
    }

    public function activer(): void
    {
        $this->update(['statut' => self::STATUT_ACTIF]);
    }

    public function enregistrerConnexion(?string $ip): void
    {
        $this->forceFill([
            'derniere_connexion_at' => now(),
            'derniere_connexion_ip' => $ip,
        ])->save();
    }
}
