<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Journal d'idempotence : une opération déjà reçue n'est jamais rejouée.
        Schema::create('operations_sync', function (Blueprint $table) {
            $table->uuid('id')->primary();                      // UUID de l'opération, généré par l'app
            $table->foreignUuid('boutique_id')->constrained('boutiques')->restrictOnDelete();
            $table->foreignUuid('boutiquier_id')->constrained('boutiquiers')->restrictOnDelete();
            $table->string('appareil')->nullable();
            $table->string('type');                             // vente, versement, retour, entree_stock, deterioration, client...
            $table->enum('statut', ['appliquee', 'deja_recue', 'rejetee']);
            $table->string('code_erreur')->nullable();
            $table->jsonb('reponse')->nullable();               // renvoyée telle quelle si l'app rejoue l'opération
            $table->timestamp('occurred_at');
            $table->timestamp('recu_at')->useCurrent();

            $table->index(['boutique_id', 'recu_at']);
            $table->index(['boutique_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operations_sync');
    }
};
