<?php

namespace App\Models;

use App\Models\Concerns\Immuable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class JournalAudit extends Model
{
    use Immuable;

    public const UPDATED_AT = null;

    protected $table = 'journal_audit';

    protected $fillable = [
        'acteur_type', 'acteur_id', 'boutique_id', 'action',
        'sujet_type', 'sujet_id', 'anciennes_valeurs', 'nouvelles_valeurs',
        'ip', 'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'anciennes_valeurs' => 'array',
            'nouvelles_valeurs' => 'array',
        ];
    }

    public function acteur(): MorphTo
    {
        return $this->morphTo();
    }

    public function sujet(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Raccourci : JournalAudit::enregistrer($admin, 'boutique.suspendue', $boutique, ['statut'=>'active'], ['statut'=>'suspendue']);
     */
    public static function enregistrer(
        Model $acteur,
        string $action,
        ?Model $sujet = null,
        ?array $avant = null,
        ?array $apres = null,
        ?string $boutiqueId = null,
    ): self {
        $boutiqueId ??= $acteur->boutique_id
            ?? ($sujet instanceof Boutique ? $sujet->getKey() : $sujet?->boutique_id);

        return static::create([
            'acteur_type' => $acteur->getMorphClass(),
            'acteur_id' => $acteur->getKey(),
            'boutique_id' => $boutiqueId,
            'action' => $action,
            'sujet_type' => $sujet?->getMorphClass(),
            'sujet_id' => $sujet?->getKey(),
            'anciennes_valeurs' => $avant,
            'nouvelles_valeurs' => $apres,
            'ip' => request()?->ip(),
            'user_agent' => mb_substr((string) request()?->userAgent(), 0, 255) ?: null,
        ]);
    }
}
