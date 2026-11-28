<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('administrateurs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nom');
            $table->string('email');
            $table->string('telephone')->nullable();
            $table->string('mot_de_passe');
            $table->string('photo_chemin')->nullable();
            $table->enum('statut', ['actif', 'desactive'])->default('actif');
            $table->timestamp('derniere_connexion_at')->nullable();
            $table->string('derniere_connexion_ip', 45)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('administrateurs');
    }
};
