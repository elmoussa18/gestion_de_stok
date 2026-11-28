<?php

use App\Http\Controllers\Boutiquier\AuthController;
use App\Http\Controllers\Boutiquier\CategorieController;
use App\Http\Controllers\Boutiquier\ClientController;
use App\Http\Controllers\Boutiquier\EmpruntController;
use App\Http\Controllers\Boutiquier\MouvementStockController;
use App\Http\Controllers\Boutiquier\ProduitController;
use App\Http\Controllers\Boutiquier\ProfilController;
use App\Http\Controllers\Boutiquier\RetourController;
use App\Http\Controllers\Boutiquier\StatistiqueController;
use App\Http\Controllers\Boutiquier\StockController;
use App\Http\Controllers\Boutiquier\SyncController;
use App\Http\Controllers\Boutiquier\VenteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API BOUTIQUIER  →  préfixe /api  (chargé dans bootstrap/app.php)
|--------------------------------------------------------------------------
| Guard : boutiquier. boutique_id est toujours déduit du token, jamais de la requête.
*/

// ───── Publiques
Route::get('sante', [SyncController::class, 'sante']);

Route::post('connexion', [AuthController::class, 'connexion'])->middleware('throttle:5,1');

// ───── Compte connecté (compte actif suffit : l'app doit pouvoir lire l'état de l'accès)
Route::middleware(['auth:boutiquier', 'abilities:boutiquier', 'boutiquier.actif', 'throttle:120,1'])->group(function () {

    Route::get('moi', [AuthController::class, 'moi']);
    Route::post('deconnexion', [AuthController::class, 'deconnexion']);
    Route::post('changer-mot-de-passe', [AuthController::class, 'changerMotDePasse']);

    // ───── Espace de travail : boutique active + abonnement valide + mot de passe déjà changé
    Route::middleware(['boutiquier.acces', 'mot-de-passe.change'])->group(function () {

        Route::post('moi/photo', [AuthController::class, 'photo']);
        Route::delete('moi/photo', [AuthController::class, 'supprimerPhoto']);

        // Profil de la boutique
        Route::get('profil', [ProfilController::class, 'show']);
        Route::put('profil', [ProfilController::class, 'update']);
        Route::post('profil/photo', [ProfilController::class, 'photo']);
        Route::delete('profil/photo', [ProfilController::class, 'supprimerPhoto']);

        // Catalogue (création et modification EN LIGNE uniquement)
        Route::apiResource('categories', CategorieController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['categories' => 'categorie']);

        Route::apiResource('produits', ProduitController::class);
        Route::post('produits/{produit}/photo', [ProduitController::class, 'photo']);
        Route::delete('produits/{produit}/photo', [ProduitController::class, 'supprimerPhoto']);

        // Stock
        Route::post('produits/{produit}/stock/entree', [StockController::class, 'entree']);
        Route::post('produits/{produit}/stock/deterioration', [StockController::class, 'deterioration']);
        Route::post('produits/{produit}/stock/inventaire', [StockController::class, 'inventaire']);

        Route::get('mouvements-stock', [MouvementStockController::class, 'index']);
        Route::put('mouvements-stock/{mouvement}', [MouvementStockController::class, 'corriger']);

        // Ventes, retours, annulations
        Route::get('ventes', [VenteController::class, 'index']);
        Route::post('ventes', [VenteController::class, 'store']);
        Route::get('ventes/{vente}', [VenteController::class, 'show']);
        Route::post('ventes/{vente}/annuler', [VenteController::class, 'annuler']);
        Route::post('ventes/{vente}/retours', [RetourController::class, 'store']);

        Route::get('retours', [RetourController::class, 'index']);
        Route::get('retours/{retour}', [RetourController::class, 'show']);

        // Clients et emprunts
        Route::apiResource('clients', ClientController::class);

        Route::get('emprunts', [EmpruntController::class, 'index']);
        Route::post('emprunts/{vente}/versements', [EmpruntController::class, 'verser']);
        Route::post('clients/{client}/versements', [EmpruntController::class, 'verserClient']);

        // Statistiques
        Route::prefix('statistiques')->group(function () {
            Route::get('resume', [StatistiqueController::class, 'resume']);
            Route::get('par-jour', [StatistiqueController::class, 'parJour']);
            Route::get('meilleurs-produits', [StatistiqueController::class, 'meilleursProduits']);
            Route::get('par-categorie', [StatistiqueController::class, 'parCategorie']);
            Route::get('etat-stock', [StatistiqueController::class, 'etatStock']);
        });

        // Synchronisation (mode hors connexion)
        Route::post('sync/push', [SyncController::class, 'push']);
        Route::get('sync/pull', [SyncController::class, 'pull']);
    });
});
