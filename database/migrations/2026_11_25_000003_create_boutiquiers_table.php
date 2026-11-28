<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boutiquiers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('boutique_id')->constrained('boutiques')->restrictOnDelete();
            $table->string('nom');
            $table->string('telephone');          // unicité partielle : voir migration finale
            $table->string('email')->nullable();   // unicité partielle : voir migration finale
            $table->string('mot_de_passe');
            $table->string('photo_chemin')->nullable();
            $table->enum('statut', ['actif', 'suspendu'])->default('actif');
            $table->timestamp('suspendu_at')->nullable();
            $table->text('motif_suspension')->nullable();
            $table->foreignUuid('suspendu_par')->nullable()->constrained('administrateurs')->nullOnDelete();
            $table->boolean('doit_changer_mot_de_passe')->default(true);
            $table->timestamp('derniere_connexion_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['boutique_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('boutiquiers');
    }
};
