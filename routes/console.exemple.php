<?php

// À ajouter dans routes/console.php

use App\Services\AbonnementService;
use Illuminate\Support\Facades\Schedule;

// Chaque nuit : passe en « expire » les abonnements dont la période de grâce est terminée.
Schedule::call(fn () => app(AbonnementService::class)->expirerEchus())
    ->dailyAt('02:00')
    ->name('abonnements-expirer')
    ->withoutOverlapping();

// Pense à lancer le planificateur en production :  * * * * * php /chemin/artisan schedule:run
