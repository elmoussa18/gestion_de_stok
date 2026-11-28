<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revisions_mouvement', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('boutique_id')->constrained('boutiques')->restrictOnDelete();
            $table->foreignUuid('mouvement_stock_id')->constrained('mouvements_stock')->restrictOnDelete();
            $table->foreignUuid('boutiquier_id')->constrained('boutiquiers')->restrictOnDelete();
            $table->jsonb('anciennes_valeurs');
            $table->jsonb('nouvelles_valeurs');
            $table->timestamp('created_at')->useCurrent();

            $table->index('mouvement_stock_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revisions_mouvement');
    }
};
