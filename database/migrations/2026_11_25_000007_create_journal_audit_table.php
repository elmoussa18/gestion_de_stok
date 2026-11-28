<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_audit', function (Blueprint $table) {
            $table->id();
            $table->uuidMorphs('acteur');                 // Administrateur ou Boutiquier
            $table->uuid('boutique_id')->nullable()->index(); // volontairement sans clé étrangère
            $table->string('action')->index();            // ex : boutique.suspendue, vente.annulee
            $table->nullableUuidMorphs('sujet');
            $table->jsonb('anciennes_valeurs')->nullable();
            $table->jsonb('nouvelles_valeurs')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_audit');
    }
};
