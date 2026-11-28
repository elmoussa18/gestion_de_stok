<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ventes', function (Blueprint $table) {
            $table->uuid('id')->primary();                      // généré par l'app = clé d'idempotence
            $table->foreignUuid('boutique_id')->constrained('boutiques')->restrictOnDelete();
            $table->foreignUuid('boutiquier_id')->constrained('boutiquiers')->restrictOnDelete();
            $table->foreignUuid('client_id')->nullable()->constrained('clients')->restrictOnDelete();
            $table->string('client_nom')->default('Client anonyme');
            $table->enum('mode_paiement', ['especes', 'mobile']);
            $table->decimal('total', 14, 2);                    // recalculé par le serveur
            $table->boolean('est_emprunt')->default(false);
            $table->decimal('montant_verse', 14, 2)->default(0);
            $table->decimal('total_retourne', 14, 2)->default(0); // CACHE : somme des retours
            $table->enum('statut', ['validee', 'annulee'])->default('validee');
            $table->boolean('a_verifier')->default(false);      // stock central insuffisant à la synchronisation
            $table->string('motif_verification')->nullable();
            $table->timestamp('annulee_at')->nullable();
            $table->foreignUuid('annulee_par')->nullable()->constrained('boutiquiers')->restrictOnDelete();
            $table->text('motif_annulation')->nullable();
            $table->timestamp('vendu_at');                      // heure de l'appareil
            $table->timestamp('recu_at')->useCurrent();         // heure du serveur
            $table->unsignedBigInteger('version_serveur')->default(0);
            $table->timestamps();

            $table->index(['boutique_id', 'vendu_at']);
            $table->index(['boutique_id', 'statut', 'est_emprunt']);
            $table->index(['boutique_id', 'client_id']);
            $table->index(['boutique_id', 'a_verifier']);
            $table->index(['boutique_id', 'version_serveur']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ventes');
    }
};
