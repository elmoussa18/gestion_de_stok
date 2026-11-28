<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unites_vente', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('boutique_id')->constrained('boutiques')->restrictOnDelete();
            $table->foreignUuid('produit_id')->constrained('produits')->restrictOnDelete();
            $table->string('nom');                              // Sac, Rouleau, kg, g, m, cm...
            $table->decimal('facteur', 14, 6);                  // nombre d'unités de base (rouleau de 20 m = 20)
            $table->decimal('prix', 14, 4);
            $table->decimal('pas', 14, 3)->default(1);
            $table->decimal('quantite_defaut', 14, 3)->default(1);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->unsignedBigInteger('version_serveur')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['boutique_id', 'version_serveur']);
            $table->index('produit_id');
        });

        // Lien circulaire produits.unite_defaut_id → unites_vente.id
        Schema::table('produits', function (Blueprint $table) {
            $table->foreign('unite_defaut_id')->references('id')->on('unites_vente')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('produits', function (Blueprint $table) {
            $table->dropForeign(['unite_defaut_id']);
        });
        Schema::dropIfExists('unites_vente');
    }
};
