<?php

namespace App\Services;

use App\Exceptions\ErreurMetier;
use App\Models\Boutiquier;
use App\Models\LigneVente;
use App\Models\MouvementStock;
use App\Models\Produit;
use App\Models\RevisionMouvement;
use App\Support\Dates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Seul point d'entrée pour faire varier un stock.
 * Chaque variation = un MouvementStock + la mise à jour du cache produits.stock_base / cout_moyen,
 * dans une transaction avec verrou sur le produit.
 */
class StockService
{
    public const REGLES_ENTREE = [
        'id' => 'sometimes|uuid',
        'quantite' => 'required|numeric|gt:0',
        'unite_nom' => 'required|string|max:50',
        'facteur' => 'required|numeric|gt:0',
        'cout_par_unite' => 'required|numeric|gt:0',
        'note' => 'nullable|string|max:255',
        'occurred_at' => 'nullable|date',
    ];

    public const REGLES_DETERIORATION = [
        'id' => 'sometimes|uuid',
        'quantite' => 'required|numeric|gt:0',
        'unite_nom' => 'required|string|max:50',
        'facteur' => 'required|numeric|gt:0',
        'motif' => 'required|string|in:Cassé,Périmé,Mouillé / humide,Perdu / volé,Autre',
        'note' => 'nullable|string|max:255',
        'occurred_at' => 'nullable|date',
    ];

    public static function formatQte(float $q): string
    {
        $s = rtrim(rtrim(number_format($q, 3, ',', ''), '0'), ',');

        return $s === '' ? '0' : $s;
    }

    public function verrouiller(string $produitId): Produit
    {
        $produit = Produit::withTrashed()->lockForUpdate()->find($produitId);

        if (! $produit) {
            throw new ErreurMetier('PRODUIT_INTROUVABLE', 'Produit introuvable.', 404);
        }

        return $produit;
    }

    // ───────────── Opérations de base (quantités en unité de base)

    public function entree(string $produitId, float $baseQty, array $o): MouvementStock
    {
        return $this->appliquer($produitId, MouvementStock::TYPE_ENTREE, $baseQty, $o);
    }

    public function deterioration(string $produitId, float $baseQty, array $o): MouvementStock
    {
        return $this->appliquer($produitId, MouvementStock::TYPE_DETERIORATION, -$baseQty, $o);
    }

    public function inventaire(string $produitId, float $nouveauStock, array $o): MouvementStock
    {
        return $this->appliquer($produitId, MouvementStock::TYPE_INVENTAIRE, 0.0, $o + ['nouveau_stock' => $nouveauStock]);
    }

    /** Sortie due à une vente. Avec autoriser_negatif (vente faite hors connexion), le stock peut passer sous zéro. */
    public function sortieVente(string $produitId, float $baseQty, array $o): MouvementStock
    {
        return $this->appliquer($produitId, MouvementStock::TYPE_VENTE, -$baseQty, $o);
    }

    /** Article rendu et remis en stock, valorisé au coût figé de la vente. */
    public function retourEnStock(string $produitId, float $baseQty, float $coutUnitaire, array $o): MouvementStock
    {
        return $this->appliquer($produitId, MouvementStock::TYPE_RETOUR, $baseQty, $o + ['cout_unitaire' => $coutUnitaire]);
    }

    // ───────────── Variantes « par unité » (ce que l'application envoie)

    public function entreeParUnite(Boutiquier $b, string $produitId, array $d): MouvementStock
    {
        $facteur = (float) $d['facteur'];
        $quantite = (float) $d['quantite'];

        return $this->entree($produitId, round($quantite * $facteur, 3), [
            'id' => $d['id'] ?? null,
            'boutiquier_id' => $b->id,
            'libelle' => self::formatQte($quantite) . ' ' . $d['unite_nom'],
            'note' => $d['note'] ?? null,
            'cout_unitaire' => round((float) $d['cout_par_unite'] / $facteur, 4),
            'occurred_at' => $d['occurred_at'] ?? null,
        ]);
    }

    public function deteriorationParUnite(Boutiquier $b, string $produitId, array $d): MouvementStock
    {
        $facteur = (float) $d['facteur'];
        $quantite = (float) $d['quantite'];

        return $this->deterioration($produitId, round($quantite * $facteur, 3), [
            'id' => $d['id'] ?? null,
            'boutiquier_id' => $b->id,
            'libelle' => self::formatQte($quantite) . ' ' . $d['unite_nom'],
            'note' => $d['motif'] . (! empty($d['note']) ? ' — ' . $d['note'] : ''),
            'occurred_at' => $d['occurred_at'] ?? null,
        ]);
    }

    // ───────────── Noyau

    private function appliquer(string $produitId, string $type, float $delta, array $o): MouvementStock
    {
        return DB::transaction(function () use ($produitId, $type, $delta, $o) {
            // Idempotence : un mouvement déjà enregistré n'est jamais rejoué.
            if (! empty($o['id']) && ($existant = MouvementStock::find($o['id']))) {
                return $existant;
            }

            $produit = $this->verrouiller($produitId);
            $avant = (float) $produit->stock_base;

            if ($type === MouvementStock::TYPE_INVENTAIRE) {
                $delta = round((float) $o['nouveau_stock'] - $avant, 3);
            }

            $apres = round($avant + $delta, 3);

            if ($apres < -0.0005 && empty($o['autoriser_negatif'])) {
                throw new ErreurMetier(
                    'STOCK_INSUFFISANT',
                    "Stock insuffisant pour « {$produit->nom} ».",
                    422,
                    ['produit_id' => $produit->id, 'stock' => $avant]
                );
            }

            $moyenneAvant = (float) $produit->cout_moyen;
            $moyenneApres = $moyenneAvant;
            $coutEntrant = (float) ($o['cout_unitaire'] ?? 0);

            // Les entrées et les retours en stock recalculent le coût moyen pondéré.
            if (in_array($type, [MouvementStock::TYPE_ENTREE, MouvementStock::TYPE_RETOUR], true) && $coutEntrant > 0) {
                $ancien = max($avant, 0.0);
                $moyenneApres = ($ancien <= 0 || $moyenneAvant <= 0)
                    ? $coutEntrant
                    : ($ancien * $moyenneAvant + $delta * $coutEntrant) / ($ancien + $delta);
                $moyenneApres = round($moyenneApres, 4);
            }

            $coutMouvement = match ($type) {
                MouvementStock::TYPE_ENTREE, MouvementStock::TYPE_RETOUR => $coutEntrant,
                MouvementStock::TYPE_INVENTAIRE => 0.0,
                default => $moyenneAvant, // vente, détérioration : valorisées au coût moyen du moment
            };

            $mouvement = (new MouvementStock())->forceFill([
                'id' => $o['id'] ?? (string) Str::uuid(),
                'boutique_id' => $produit->boutique_id,
                'produit_id' => $produit->id,
                'boutiquier_id' => $o['boutiquier_id'],
                'type' => $type,
                'delta' => $delta,
                'avant' => $avant,
                'apres' => $apres,
                'libelle' => $o['libelle'] ?? '',
                'note' => $o['note'] ?? null,
                'cout_unitaire' => $coutMouvement,
                'cout_moyen_avant' => $moyenneAvant,
                'cout_moyen_apres' => $moyenneApres,
                'occurred_at' => Dates::utc($o['occurred_at'] ?? null),
                'recu_at' => now(),
            ]);
            $mouvement->save();

            $produit->forceFill(['stock_base' => $apres, 'cout_moyen' => $moyenneApres])->save();

            return $mouvement;
        });
    }

    // ───────────── Correction d'une entrée ou d'une détérioration

    /**
     * Corrige un mouvement puis recalcule en chaîne tous les mouvements suivants du même produit
     * (stock avant/après et coût moyen). L'ordre de la chaîne est celui d'arrivée (colonne seq).
     */
    public function corriger(
        string $mouvementId,
        float $baseQty,
        float $coutUnitaire,
        string $libelle,
        ?string $note,
        string $boutiquierId,
    ): MouvementStock {
        return DB::transaction(function () use ($mouvementId, $baseQty, $coutUnitaire, $libelle, $note, $boutiquierId) {
            $initial = MouvementStock::find($mouvementId)
                ?? throw new ErreurMetier('MOUVEMENT_INTROUVABLE', 'Mouvement introuvable.', 404);

            $produit = $this->verrouiller($initial->produit_id);
            $mouvement = MouvementStock::query()->lockForUpdate()->find($mouvementId);

            if (! $mouvement->estCorrigeable()) {
                throw new ErreurMetier('MOUVEMENT_NON_CORRIGEABLE', 'Ce mouvement ne peut pas être corrigé.');
            }

            $suivants = MouvementStock::query()
                ->where('produit_id', $produit->id)
                ->where('seq', '>', $mouvement->seq)
                ->orderBy('seq')
                ->lockForUpdate()
                ->get();

            // Chaîne à recalculer : le mouvement corrigé puis tous les suivants (ordre d'arrivée).
            $chaine = collect([$mouvement])->concat($suivants);

            $estEntree = $mouvement->type === MouvementStock::TYPE_ENTREE;
            $nouveauDelta = $estEntree ? $baseQty : -$baseQty;
            $ecart = $nouveauDelta - (float) $mouvement->delta;

            // Le stock ne doit jamais devenir négatif à cause de la correction.
            if ($ecart < 0) {
                foreach ($chaine as $x) {
                    if ((float) $x->apres + $ecart < -0.0005) {
                        throw new ErreurMetier('STOCK_NEGATIF', 'Impossible : le stock deviendrait négatif (une opération plus récente manquerait de stock).');
                    }
                }
            }

            $anciennes = [
                'delta' => (float) $mouvement->delta,
                'libelle' => $mouvement->libelle,
                'note' => $mouvement->note,
                'cout_unitaire' => (float) $mouvement->cout_unitaire,
            ];

            if ($mouvement->valeur_origine === null) {
                $mouvement->valeur_origine = ($estEntree && (float) $mouvement->cout_unitaire > 0)
                    ? $mouvement->libelle . ' • revient ' . self::formatQte((float) $mouvement->cout_unitaire) . ' / unité de base'
                    : $mouvement->libelle;
            }

            $mouvement->delta = $nouveauDelta;
            $mouvement->libelle = $libelle;
            $mouvement->note = $note;
            if ($estEntree) {
                $mouvement->cout_unitaire = $coutUnitaire;
            }
            $mouvement->est_corrige = true;

            // Recalcul en chaîne
            $stock = (float) $mouvement->avant;
            $moyenne = (float) $mouvement->cout_moyen_avant;

            foreach ($chaine as $x) {
                $x->avant = $stock;
                $x->cout_moyen_avant = $moyenne;
                $stock = round($stock + (float) $x->delta, 3);

                if (in_array($x->type, [MouvementStock::TYPE_ENTREE, MouvementStock::TYPE_RETOUR], true) && (float) $x->cout_unitaire > 0) {
                    $ancien = max((float) $x->avant, 0.0);
                    $moyenne = ($ancien <= 0 || $moyenne <= 0)
                        ? (float) $x->cout_unitaire
                        : ($ancien * $moyenne + (float) $x->delta * (float) $x->cout_unitaire) / ($ancien + (float) $x->delta);
                    $moyenne = round($moyenne, 4);
                }

                if (in_array($x->type, [MouvementStock::TYPE_DETERIORATION, MouvementStock::TYPE_VENTE], true)) {
                    $x->cout_unitaire = $moyenne;

                    if ($x->type === MouvementStock::TYPE_VENTE) {
                        // Le bénéfice des ventes suivantes suit le nouveau coût moyen.
                        LigneVente::where('mouvement_stock_id', $x->id)->update(['cout_unitaire' => $moyenne]);
                    }
                }

                $x->apres = $stock;
                $x->cout_moyen_apres = $moyenne;
                $x->save();
            }

            $produit->forceFill(['stock_base' => $stock, 'cout_moyen' => $moyenne])->save();

            (new RevisionMouvement())->forceFill([
                'boutique_id' => $produit->boutique_id,
                'mouvement_stock_id' => $mouvement->id,
                'boutiquier_id' => $boutiquierId,
                'anciennes_valeurs' => $anciennes,
                'nouvelles_valeurs' => [
                    'delta' => $nouveauDelta,
                    'libelle' => $libelle,
                    'note' => $note,
                    'cout_unitaire' => (float) $mouvement->cout_unitaire,
                ],
            ])->save();

            return $mouvement->fresh();
        });
    }

    /** Variante « par unité » utilisée par l'écran de correction. */
    public function corrigerParUnite(Boutiquier $b, MouvementStock $m, array $d): MouvementStock
    {
        $facteur = (float) $d['facteur'];
        $quantite = (float) $d['quantite'];
        $estEntree = $m->type === MouvementStock::TYPE_ENTREE;

        return $this->corriger(
            $m->id,
            round($quantite * $facteur, 3),
            $estEntree ? round((float) $d['cout_par_unite'] / $facteur, 4) : (float) $m->cout_unitaire,
            self::formatQte($quantite) . ' ' . $d['unite_nom'],
            $estEntree
                ? ($d['note'] ?? null)
                : ($d['motif'] . (! empty($d['note']) ? ' — ' . $d['note'] : '')),
            $b->id,
        );
    }
}
