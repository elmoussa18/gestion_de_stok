<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * Enregistrement comptable : jamais modifié ni supprimé.
 * Une correction passe par une nouvelle écriture (retour, annulation...).
 */
trait Immuable
{
    public static function bootImmuable(): void
    {
        static::updating(function () {
            throw new LogicException(static::class . ' est immuable : modification interdite.');
        });

        static::deleting(function () {
            throw new LogicException(static::class . ' est immuable : suppression interdite.');
        });
    }
}
