<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class Dates
{
    /**
     * Convertit une date envoyée par l'appareil en UTC (stockage).
     * Une date vide ou située dans le futur (horloge détraquée) devient "maintenant".
     */
    public static function utc(mixed $valeur): Carbon
    {
        if (blank($valeur)) {
            return now();
        }

        $date = Carbon::parse($valeur)->utc();

        return $date->gt(now()->addMinutes(10)) ? now() : $date;
    }
}
