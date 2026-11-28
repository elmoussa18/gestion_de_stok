<?php

namespace App\Http\Middleware;

use App\Exceptions\ErreurMetier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Vérifie seulement le compte (utilisé pour moi / déconnexion / changement de mot de passe). */
class BoutiquierActif
{
    public function handle(Request $request, Closure $next): Response
    {
        $boutiquier = $request->user('boutiquier');

        if (! $boutiquier || ! $boutiquier->estActif()) {
            throw ErreurMetier::blocage('COMPTE_SUSPENDU');
        }

        return $next($request);
    }
}
