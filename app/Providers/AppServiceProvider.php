<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Sanctum v4+ ne charge plus ses migrations tout seul :
        // ta propre migration de tokens UUID est donc la seule utilisée.
    }

    public function boot(): void
    {
        // ton code existant ici
    }
}