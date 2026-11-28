<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ordre d'ARRIVÉE des mouvements de stock, indispensable pour recalculer la chaîne
 * (stock avant/après, coût moyen) quand on corrige un ancien mouvement.
 * occurred_at ne convient pas : une vente faite hors connexion arrive après d'autres mouvements.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE mouvements_stock ADD COLUMN seq BIGSERIAL');
        DB::statement('CREATE UNIQUE INDEX mouvements_stock_seq_unique ON mouvements_stock (seq)');
        DB::statement('CREATE INDEX mouvements_stock_produit_seq ON mouvements_stock (produit_id, seq)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS mouvements_stock_produit_seq');
        DB::statement('DROP INDEX IF EXISTS mouvements_stock_seq_unique');
        DB::statement('ALTER TABLE mouvements_stock DROP COLUMN IF EXISTS seq');
    }
};
