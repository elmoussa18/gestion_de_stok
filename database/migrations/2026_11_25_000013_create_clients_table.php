<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('boutique_id')->constrained('boutiques')->restrictOnDelete();
            $table->string('nom');
            $table->string('telephone')->nullable();
            $table->unsignedBigInteger('version_serveur')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['boutique_id', 'nom']);
            $table->index(['boutique_id', 'version_serveur']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clients');
    }
};
