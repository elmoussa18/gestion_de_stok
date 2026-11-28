<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un retour est un événement : la vente d'origine n'est jamais réécrite.
        Schema::create('retours', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('boutique_id')->constrained('boutiques')->restrictOnDelete();
            $table->foreignUuid('vente_id')->constrained('ventes')->restrictOnDelete();
            $table->foreignUuid('boutiquier_id')->constrained('boutiquiers')->restrictOnDelete();
            $table->enum('type', ['partiel', 'annulation']);
            $table->enum('motif', ['defectueux', 'erreur_saisie', 'client_renonce', 'autre']);
            $table->text('note')->nullable();
            $table->decimal('montant_total', 14, 2);            // valeur des articles rendus
            $table->decimal('montant_deduit_dette', 14, 2)->default(0);
            $table->decimal('montant_rembourse', 14, 2)->default(0);
            $table->enum('mode_remboursement', ['especes', 'mobile'])->nullable();
            $table->timestamp('retourne_at');
            $table->timestamp('recu_at')->useCurrent();
            $table->unsignedBigInteger('version_serveur')->default(0);
            $table->timestamps();

            $table->index(['vente_id']);
            $table->index(['boutique_id', 'retourne_at']);
            $table->index(['boutique_id', 'version_serveur']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retours');
    }
};
