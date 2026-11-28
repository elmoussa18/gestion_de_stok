<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
public function up(): void
{
    Schema::create('abonnements', function (Blueprint $table) {
        $table->uuid('id')->primary();
        $table->foreignUuid('boutique_id')->constrained('boutiques')->restrictOnDelete();
        $table->foreignUuid('plan_id')->constrained('plans')->restrictOnDelete();
        $table->date('debut_at');
        $table->date('fin_at');
        $table->enum('statut', ['actif', 'expire', 'annule'])->default('actif');
        $table->decimal('prix_applique', 14, 2);
        $table->uuid('renouvelle_de_id')->nullable();   // sans contrainte pour l'instant
        $table->timestamp('annule_at')->nullable();
        $table->text('motif_annulation')->nullable();
        $table->foreignUuid('cree_par')->constrained('administrateurs')->restrictOnDelete();
        $table->timestamps();

        $table->index(['boutique_id', 'statut', 'fin_at']);
    });

    // La clé primaire existe maintenant : on peut ajouter l'auto-référence.
    Schema::table('abonnements', function (Blueprint $table) {
        $table->foreign('renouvelle_de_id')
              ->references('id')
              ->on('abonnements')
              ->nullOnDelete();
    });
}

    public function down(): void
    {
        Schema::dropIfExists('abonnements');
    }
};
