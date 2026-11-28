<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un paiement n'est jamais modifié ni supprimé (trace comptable).
        Schema::create('paiements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('boutique_id')->constrained('boutiques')->restrictOnDelete();
            $table->foreignUuid('abonnement_id')->nullable()->constrained('abonnements')->restrictOnDelete();
            $table->enum('type', ['inscription', 'abonnement']);
            $table->decimal('montant', 14, 2);
            $table->enum('mode', ['especes', 'mobile', 'virement']);
            $table->string('reference')->nullable();
            $table->string('numero_facture')->unique();
            $table->timestamp('paye_at');
            $table->foreignUuid('enregistre_par')->constrained('administrateurs')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['boutique_id', 'paye_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paiements');
    }
};
