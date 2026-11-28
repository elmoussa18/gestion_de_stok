<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('produits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('boutique_id')->constrained('boutiques')->restrictOnDelete();
            $table->foreignUuid('categorie_id')->constrained('categories')->restrictOnDelete();
            $table->string('nom');
            $table->enum('unite_base', ['kg', 'L', 'piece', 'm', 'm2']); // non modifiable après création
            $table->decimal('prix_base', 14, 4);
            $table->decimal('stock_base', 14, 3)->default(0);   // CACHE : recalculable depuis mouvements_stock
            $table->decimal('cout_moyen', 14, 4)->default(0);
            $table->decimal('seuil_alerte', 14, 3)->default(0);
            $table->uuid('unite_defaut_id')->nullable();         // FK ajoutée dans la migration unites_vente
            $table->string('photo_chemin')->nullable();          // ex : boutiques/{id}/produits/{id}.jpg
            $table->boolean('est_actif')->default(true);
            $table->unsignedBigInteger('version_serveur')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['boutique_id', 'categorie_id']);
            $table->index(['boutique_id', 'nom']);
            $table->index(['boutique_id', 'version_serveur']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('produits');
    }
};
