<?php

// À ADAPTER dans bootstrap/app.php (Laravel 11 / 12). Ne remplace pas ton fichier aveuglément :
// reprends les blocs "then:", "alias" et "shouldRenderJsonWhen".

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: function () {
            // /api/admin/...  → administrateurs
            Route::middleware('api')
                ->prefix('api/admin')
                ->name('admin.')
                ->group(base_path('routes/administrateur.php'));

            // /api/...        → boutiquiers
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/boutiquier.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
            'administrateur.actif' => \App\Http\Middleware\AdministrateurActif::class,
            'boutiquier.actif' => \App\Http\Middleware\BoutiquierActif::class,
            'boutiquier.acces' => \App\Http\Middleware\BoutiquierAcces::class,
            'mot-de-passe.change' => \App\Http\Middleware\MotDePasseChange::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // API uniquement : toujours répondre en JSON (jamais de redirection vers /login).
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $e) => true);
    })
    ->create();
