<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boutiques', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nom');
            $table->string('slug')->unique();
            $table->string('gerant');
            $table->string('telephone')->nullable();
            $table->string('adresse')->nullable();
            $table->string('photo_chemin')->nullable();
            $table->string('fuseau_horaire')->default('Africa/Dakar');
            $table->unsignedSmallInteger('delai_retour_jours')->nullable(); // null = illimité
            $table->enum('statut', ['en_attente', 'active', 'suspendue'])->default('en_attente');
            $table->text('motif_suspension')->nullable();
            $table->timestamp('suspendue_at')->nullable();
            $table->timestamp('activee_at')->nullable();
            $table->foreignUuid('cree_par')->constrained('administrateurs')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('statut');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('boutiques');
    }
};
