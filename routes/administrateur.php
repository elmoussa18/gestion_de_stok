<?php

use App\Http\Controllers\Administrateur\AbonnementController;
use App\Http\Controllers\Administrateur\AdministrateurController;
use App\Http\Controllers\Administrateur\AuthController;
use App\Http\Controllers\Administrateur\BoutiqueController;
use App\Http\Controllers\Administrateur\BoutiquierController;
use App\Http\Controllers\Administrateur\JournalAuditController;
use App\Http\Controllers\Administrateur\PaiementController;
use App\Http\Controllers\Administrateur\PlanController;
use App\Http\Controllers\Administrateur\TableauDeBordController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API ADMINISTRATEUR  →  préfixe /api/admin  (chargé dans bootstrap/app.php)
|--------------------------------------------------------------------------
| Guard : administrateur. Un token de boutiquier est refusé ici (autre modèle + autre capacité).
*/

Route::post('connexion', [AuthController::class, 'connexion'])
    ->middleware('throttle:5,1')
    ->name('connexion');

Route::middleware(['auth:administrateur', 'abilities:administrateur', 'administrateur.actif'])->group(function () {

    // ───── Compte
    Route::get('moi', [AuthController::class, 'moi']);
    Route::post('deconnexion', [AuthController::class, 'deconnexion']);
    Route::post('changer-mot-de-passe', [AuthController::class, 'changerMotDePasse']);
    Route::post('moi/photo', [AuthController::class, 'photo']);

    Route::get('tableau-de-bord', TableauDeBordController::class);

    // ───── Administrateurs
    Route::apiResource('administrateurs', AdministrateurController::class);
    Route::post('administrateurs/{administrateur}/desactiver', [AdministrateurController::class, 'desactiver']);
    Route::post('administrateurs/{administrateur}/activer', [AdministrateurController::class, 'activer']);

    // ───── Boutiques
    Route::apiResource('boutiques', BoutiqueController::class);
    Route::post('boutiques/{boutique}/suspendre', [BoutiqueController::class, 'suspendre']);
    Route::post('boutiques/{boutique}/activer', [BoutiqueController::class, 'activer']);
    Route::post('boutiques/{boutique}/photo', [BoutiqueController::class, 'photo']);

    // ───── Comptes boutiquier d'une boutique
    Route::get('boutiques/{boutique}/boutiquiers', [BoutiquierController::class, 'index']);
    Route::post('boutiques/{boutique}/boutiquiers', [BoutiquierController::class, 'store']);

    Route::get('boutiquiers/{boutiquier}', [BoutiquierController::class, 'show']);
    Route::put('boutiquiers/{boutiquier}', [BoutiquierController::class, 'update']);
    Route::delete('boutiquiers/{boutiquier}', [BoutiquierController::class, 'destroy']);
    Route::post('boutiquiers/{boutiquier}/suspendre', [BoutiquierController::class, 'suspendre']);
    Route::post('boutiquiers/{boutiquier}/activer', [BoutiquierController::class, 'activer']);
    Route::post('boutiquiers/{boutiquier}/reinitialiser-mot-de-passe', [BoutiquierController::class, 'reinitialiserMotDePasse']);
    Route::post('boutiquiers/{boutiquier}/photo', [BoutiquierController::class, 'photo']);

    // ───── Tarifs, abonnements, paiements
    Route::apiResource('plans', PlanController::class);

    Route::get('abonnements', [AbonnementController::class, 'index']);
    Route::post('abonnements', [AbonnementController::class, 'store']);
    Route::post('abonnements/{abonnement}/renouveler', [AbonnementController::class, 'renouveler']);
    Route::post('abonnements/{abonnement}/annuler', [AbonnementController::class, 'annuler']);

    Route::get('paiements', [PaiementController::class, 'index']);
    Route::post('paiements', [PaiementController::class, 'store']);
    Route::get('paiements/{paiement}', [PaiementController::class, 'show']);

    // ───── Audit
    Route::get('journal-audit', [JournalAuditController::class, 'index']);
});
