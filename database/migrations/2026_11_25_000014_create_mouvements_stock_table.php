<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mouvements_stock', function (Blueprint $table) {
            $table->uuid('id')->primary();                      // généré par l'app (hors connexion)
            $table->foreignUuid('boutique_id')->constrained('boutiques')->restrictOnDelete();
            $table->foreignUuid('produit_id')->constrained('produits')->restrictOnDelete();
            $table->foreignUuid('boutiquier_id')->constrained('boutiquiers')->restrictOnDelete();
            $table->enum('type', ['entree', 'inventaire', 'deterioration', 'vente', 'retour']);
            $table->decimal('delta', 14, 3);                    // signé, en unité de base
            $table->decimal('avant', 14, 3);
            $table->decimal('apres', 14, 3);
            $table->string('libelle')->default('');             // ex : "5 Sac"
            $table->text('note')->nullable();                   // fournisseur, motif, client...
            $table->decimal('cout_unitaire', 14, 4)->default(0);
            $table->decimal('cout_moyen_avant', 14, 4)->default(0);
            $table->decimal('cout_moyen_apres', 14, 4)->default(0);
            $table->boolean('est_corrige')->default(false);
            $table->string('valeur_origine')->nullable();
            $table->timestamp('occurred_at');                   // heure de l'appareil
            $table->timestamp('recu_at')->useCurrent();         // heure du serveur
            $table->unsignedBigInteger('version_serveur')->default(0);
            $table->timestamps();

            $table->index(['produit_id', 'occurred_at']);
            $table->index(['boutique_id', 'occurred_at']);
            $table->index(['boutique_id', 'type']);
            $table->index(['boutique_id', 'version_serveur']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mouvements_stock');
    }
};
