<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lignes_retour', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('boutique_id')->constrained('boutiques')->restrictOnDelete();
            $table->foreignUuid('retour_id')->constrained('retours')->restrictOnDelete();
            $table->foreignUuid('ligne_vente_id')->constrained('lignes_vente')->restrictOnDelete();
            $table->foreignUuid('produit_id')->constrained('produits')->restrictOnDelete();
            $table->decimal('quantite', 14, 3);                 // dans l'unité de la vente
            $table->decimal('quantite_base', 14, 3);
            $table->decimal('prix_unitaire', 14, 4);            // prix payé (copié de la ligne de vente)
            $table->decimal('montant', 14, 2);
            $table->decimal('cout_unitaire', 14, 4)->default(0);
            $table->boolean('remis_en_stock')->default(true);   // false = cassé / inutilisable
            $table->foreignUuid('mouvement_stock_id')->nullable()->constrained('mouvements_stock')->restrictOnDelete();
            $table->unsignedBigInteger('version_serveur')->default(0);
            $table->timestamps();

            $table->index('retour_id');
            $table->index('ligne_vente_id');
            $table->index(['boutique_id', 'version_serveur']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lignes_retour');
    }
};
