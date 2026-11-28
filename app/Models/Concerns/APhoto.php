<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Storage;

/**
 * Photo stockée sur le disque "public" (php artisan storage:link).
 * En base : le chemin relatif (photo_chemin). L'API expose photo_url.
 */
trait APhoto
{
    public function initializeAPhoto(): void
    {
        $this->append('photo_url');
    }

    /**
     * URL publique de la photo.
     *
     * asset() reprend l'adresse utilisée PAR LA REQUÊTE (127.0.0.1, 10.0.2.2, IP du PC…),
     * donc l'image s'affiche quel que soit l'appareil. Storage::url() dépendrait de APP_URL,
     * qui vaut souvent « http://localhost » et casserait les images sur un émulateur ou un téléphone.
     * Nécessite : php artisan storage:link  (lien public/storage → storage/app/public).
     */
    protected function photoUrl(): Attribute
    {
        return Attribute::get(function () {
            if (! $this->photo_chemin) {
                return null;
            }

            return asset('storage/' . ltrim($this->photo_chemin, '/'));
        });
    }

    /** Enregistre le nouveau chemin et supprime l'ancien fichier. */
    public function remplacerPhoto(?string $nouveauChemin): void
    {
        $ancien = $this->photo_chemin;

        $this->update(['photo_chemin' => $nouveauChemin]);

        if ($ancien && $ancien !== $nouveauChemin) {
            Storage::disk('public')->delete($ancien);
        }
    }
}
