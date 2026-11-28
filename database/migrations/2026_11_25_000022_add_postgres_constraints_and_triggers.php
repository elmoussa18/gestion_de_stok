<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tables synchronisées vers l'app (colonne version_serveur). */
    private array $tablesSync = [
        'categories', 'produits', 'unites_vente', 'clients',
        'mouvements_stock', 'ventes', 'lignes_vente',
        'versements', 'retours', 'lignes_retour',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return; // ces règles reposent sur PostgreSQL
        }

        // ── Unicités partielles (compatibles avec la suppression douce)
        DB::statement('CREATE UNIQUE INDEX administrateurs_email_unique ON administrateurs (lower(email)) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX boutiquiers_telephone_unique ON boutiquiers (telephone) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX boutiquiers_email_unique ON boutiquiers (lower(email)) WHERE deleted_at IS NULL AND email IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX categories_boutique_nom_unique ON categories (boutique_id, lower(nom)) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX unites_vente_produit_nom_unique ON unites_vente (produit_id, lower(nom)) WHERE deleted_at IS NULL');

        // ── Règles métier vérifiées par la base
        DB::statement('ALTER TABLE abonnements ADD CONSTRAINT abonnements_dates_ok CHECK (fin_at > debut_at)');
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        DB::statement("ALTER TABLE abonnements ADD CONSTRAINT abonnements_pas_de_chevauchement
            EXCLUDE USING gist (boutique_id WITH =, daterange(debut_at, fin_at, '[)') WITH &&)
            WHERE (statut = 'actif')");

        DB::statement('ALTER TABLE paiements ADD CONSTRAINT paiements_montant_ok CHECK (montant > 0)');
        DB::statement('ALTER TABLE unites_vente ADD CONSTRAINT unites_vente_facteur_ok CHECK (facteur > 0 AND prix >= 0 AND pas > 0)');
        DB::statement('ALTER TABLE ventes ADD CONSTRAINT ventes_montants_ok CHECK (
            total >= 0 AND montant_verse >= 0 AND montant_verse <= total
            AND total_retourne >= 0 AND total_retourne <= total)');
        DB::statement('ALTER TABLE lignes_vente ADD CONSTRAINT lignes_vente_quantites_ok CHECK (
            quantite > 0 AND quantite_base > 0 AND quantite_retournee >= 0 AND quantite_retournee <= quantite)');
        DB::statement('ALTER TABLE versements ADD CONSTRAINT versements_montant_ok CHECK (montant > 0)');
        DB::statement('ALTER TABLE retours ADD CONSTRAINT retours_montants_ok CHECK (
            montant_total > 0 AND montant_deduit_dette >= 0 AND montant_rembourse >= 0
            AND montant_deduit_dette + montant_rembourse <= montant_total)');
        DB::statement('ALTER TABLE lignes_retour ADD CONSTRAINT lignes_retour_quantites_ok CHECK (quantite > 0 AND quantite_base > 0)');

        // ── Version serveur : curseur de synchronisation (pull)
        DB::statement('CREATE SEQUENCE IF NOT EXISTS version_serveur_seq');
        DB::statement('CREATE OR REPLACE FUNCTION set_version_serveur() RETURNS trigger AS $$
            BEGIN
                NEW.version_serveur := nextval(\'version_serveur_seq\');
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql');

        foreach ($this->tablesSync as $t) {
            DB::statement("CREATE TRIGGER {$t}_version_serveur BEFORE INSERT OR UPDATE ON {$t}
                FOR EACH ROW EXECUTE FUNCTION set_version_serveur()");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->tablesSync as $t) {
            DB::statement("DROP TRIGGER IF EXISTS {$t}_version_serveur ON {$t}");
        }
        DB::statement('DROP FUNCTION IF EXISTS set_version_serveur()');
        DB::statement('DROP SEQUENCE IF EXISTS version_serveur_seq');

        DB::statement('ALTER TABLE lignes_retour DROP CONSTRAINT IF EXISTS lignes_retour_quantites_ok');
        DB::statement('ALTER TABLE retours DROP CONSTRAINT IF EXISTS retours_montants_ok');
        DB::statement('ALTER TABLE versements DROP CONSTRAINT IF EXISTS versements_montant_ok');
        DB::statement('ALTER TABLE lignes_vente DROP CONSTRAINT IF EXISTS lignes_vente_quantites_ok');
        DB::statement('ALTER TABLE ventes DROP CONSTRAINT IF EXISTS ventes_montants_ok');
        DB::statement('ALTER TABLE unites_vente DROP CONSTRAINT IF EXISTS unites_vente_facteur_ok');
        DB::statement('ALTER TABLE paiements DROP CONSTRAINT IF EXISTS paiements_montant_ok');
        DB::statement('ALTER TABLE abonnements DROP CONSTRAINT IF EXISTS abonnements_pas_de_chevauchement');
        DB::statement('ALTER TABLE abonnements DROP CONSTRAINT IF EXISTS abonnements_dates_ok');

        DB::statement('DROP INDEX IF EXISTS unites_vente_produit_nom_unique');
        DB::statement('DROP INDEX IF EXISTS categories_boutique_nom_unique');
        DB::statement('DROP INDEX IF EXISTS boutiquiers_email_unique');
        DB::statement('DROP INDEX IF EXISTS boutiquiers_telephone_unique');
        DB::statement('DROP INDEX IF EXISTS administrateurs_email_unique');
    }
};
