<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lignes_vente', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('boutique_id')->constrained('boutiques')->restrictOnDelete();
            $table->foreignUuid('vente_id')->constrained('ventes')->restrictOnDelete();
            $table->foreignUuid('produit_id')->constrained('produits')->restrictOnDelete();
            $table->string('produit_nom');                      // copie figée
            $table->string('unite_nom');                        // copie figée
            $table->decimal('facteur', 14, 6);                  // copie figée
            $table->decimal('quantite', 14, 3);                 // dans l'unité vendue
            $table->decimal('quantite_base', 14, 3);            // ce qui sort du stock
            $table->decimal('prix_normal', 14, 4);
            $table->decimal('prix_unitaire', 14, 4);            // prix appliqué (rabais ou hausse)
            $table->decimal('total_ligne', 14, 2);
            $table->decimal('cout_unitaire', 14, 4)->default(0); // coût moyen figé, par unité de base
            $table->decimal('quantite_retournee', 14, 3)->default(0); // CACHE
            $table->foreignUuid('mouvement_stock_id')->constrained('mouvements_stock')->restrictOnDelete();
            $table->unsignedBigInteger('version_serveur')->default(0);
            $table->timestamps();

            $table->index('vente_id');
            $table->index(['produit_id', 'created_at']);
            $table->index(['boutique_id', 'version_serveur']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lignes_vente');
    }
};
