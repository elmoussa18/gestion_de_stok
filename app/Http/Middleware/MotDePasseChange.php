<?php

namespace App\Http\Middleware;

use App\Exceptions\ErreurMetier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MotDePasseChange
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user('boutiquier')?->doit_changer_mot_de_passe) {
            throw ErreurMetier::blocage('CHANGEMENT_MOT_DE_PASSE_REQUIS');
        }

        return $next($request);
    }
}
