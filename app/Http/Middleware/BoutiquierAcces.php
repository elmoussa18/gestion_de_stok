<?php

namespace App\Http\Middleware;

use App\Exceptions\ErreurMetier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Compte actif + boutique active + abonnement valide (période de grâce comprise).
 * Même logique et même ordre que la connexion : Boutiquier::codeBlocage().
 */
class BoutiquierAcces
{
    public function handle(Request $request, Closure $next): Response
    {
        $boutiquier = $request->user('boutiquier');

        if (! $boutiquier) {
            throw ErreurMetier::blocage('COMPTE_SUSPENDU');
        }

        // null = tout est en règle
        if ($code = $boutiquier->codeBlocage()) {
            throw ErreurMetier::blocage($code);
        }

        return $next($request);
    }
}
