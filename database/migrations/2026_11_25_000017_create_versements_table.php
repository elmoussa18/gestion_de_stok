<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Acompte et remboursements d'emprunt. Jamais modifiés.
        Schema::create('versements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('boutique_id')->constrained('boutiques')->restrictOnDelete();
            $table->foreignUuid('vente_id')->constrained('ventes')->restrictOnDelete();
            $table->foreignUuid('boutiquier_id')->constrained('boutiquiers')->restrictOnDelete();
            $table->decimal('montant', 14, 2);
            $table->enum('mode', ['especes', 'mobile']);
            $table->boolean('est_acompte')->default(false);
            $table->timestamp('verse_at');
            $table->timestamp('recu_at')->useCurrent();
            $table->unsignedBigInteger('version_serveur')->default(0);
            $table->timestamps();

            $table->index(['vente_id', 'verse_at']);
            $table->index(['boutique_id', 'verse_at']);
            $table->index(['boutique_id', 'version_serveur']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('versements');
    }
};
