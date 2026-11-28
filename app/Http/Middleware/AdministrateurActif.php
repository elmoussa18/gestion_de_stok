<?php

namespace App\Http\Middleware;

use App\Exceptions\ErreurMetier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdministrateurActif
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('administrateur');

        if (! $admin || ! $admin->estActif()) {
            throw ErreurMetier::blocage('ADMIN_DESACTIVE');
        }

        return $next($request);
    }
}
