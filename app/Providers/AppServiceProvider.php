<?php

namespace App\Providers;

use App\Models\Administrateur;
use App\Models\Boutiquier;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
   // public function register(): void
    //{
        // On utilise notre propre migration de tokens (identifiants UUID).
    //    Sanctum::ignoreMigrations();
   // }

   // public function boot(): void
   // {
        // Noms courts dans acteur_type / tokenable_type (au lieu des noms de classes).
        // morphMap (et non enforceMorphMap) : les modèles non listés restent utilisables.
      //  Relation::morphMap([
       //     'administrateur' => Administrateur::class,
      //      'boutiquier' => Boutiquier::class,
       // ]);
   // }
}
