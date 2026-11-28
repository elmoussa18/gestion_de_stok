<?php

namespace App\Services;

use App\Exceptions\ErreurMetier;
use App\Models\Boutique;
use App\Models\MouvementStock;
use App\Models\Produit;
use App\Models\Vente;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Toutes les statistiques sont NETTES des retours et excluent les ventes annulées.
 * Les jours sont ceux du fuseau horaire de la boutique (stockage en UTC).
 */
class StatistiqueService
{
    /** Part non retournée d'une ligne de vente. */
    private const RATIO = '((l.quantite - l.quantite_retournee) / NULLIF(l.quantite, 0))';

    /** @return array{tz:string,du:string,au:string,jours:int,debut:Carbon,fin:Carbon} bornes en UTC */
    public function periode(Boutique $boutique, ?string $du, ?string $au): array
    {
        $tz = $boutique->fuseau_horaire ?: 'Africa/Dakar';
        $fin = Carbon::parse($au ?: 'today', $tz)->endOfDay();
        $debut = Carbon::parse($du ?: $fin->copy()->subDays(6)->toDateString(), $tz)->startOfDay();

        if ($debut->gt($fin)) {
            throw new ErreurMetier('PERIODE_INVALIDE', 'La date de début est après la date de fin.');
        }

        $jours = (int) $debut->diffInDays($fin) + 1;

        if ($jours > 400) {
            throw new ErreurMetier('PERIODE_TROP_LONGUE', 'La période ne peut pas dépasser 400 jours.');
        }

        return [
            'tz' => $tz,
            'du' => $debut->toDateString(),
            'au' => $fin->toDateString(),
            'jours' => $jours,
            'debut' => $debut->copy()->utc(),
            'fin' => $fin->copy()->utc(),
        ];
    }

    public function resume(Boutique $boutique, array $p): array
    {
        $actuel = $this->totaux($boutique->id, $p['debut'], $p['fin']);

        $debutPrec = $p['debut']->copy()->subDays($p['jours']);
        $finPrec = $p['debut']->copy()->subSecond();
        $precedent = $this->totaux($boutique->id, $debutPrec, $finPrec);

        $pertes = MouvementStock::pourBoutique($boutique->id)
            ->where('type', MouvementStock::TYPE_DETERIORATION)
            ->whereBetween('occurred_at', $this->bornes($p['debut'], $p['fin']))
            ->selectRaw('COALESCE(SUM(-delta * cout_unitaire), 0) as perte, COUNT(*) as nb')
            ->first();

        return [
            'periode' => ['du' => $p['du'], 'au' => $p['au'], 'jours' => $p['jours']],
            'chiffre_affaires' => $actuel['ca'],
            'benefice' => $actuel['benefice'],
            'marge_pourcent' => $actuel['ca'] > 0 ? round($actuel['benefice'] / $actuel['ca'] * 100, 1) : 0.0,
            'nb_ventes' => $actuel['nb'],
            'panier_moyen' => $actuel['nb'] > 0 ? round($actuel['ca'] / $actuel['nb'], 2) : 0.0,
            'reste_a_recevoir' => $actuel['reste'],
            'encaisse' => round($actuel['ca'] - $actuel['reste'], 2),
            'paiements' => [
                'especes' => $actuel['especes'],
                'mobile' => $actuel['mobile'],
                'credit' => $actuel['credit'],
            ],
            'perte_deterioration' => round((float) $pertes->perte, 2),
            'nb_deteriorations' => (int) $pertes->nb,
            'cout_inconnu' => $actuel['sans_cout'] > 0, // le bénéfice est alors surestimé
            'precedent' => [
                'chiffre_affaires' => $precedent['ca'],
                'benefice' => $precedent['benefice'],
                'evolution_ca' => $this->evolution($actuel['ca'], $precedent['ca']),
                'evolution_benefice' => $this->evolution($actuel['benefice'], $precedent['benefice']),
            ],
        ];
    }

    public function parJour(Boutique $boutique, array $p): array
    {
        $tz = DB::getPdo()->quote($p['tz']);

        $lignes = Vente::pourBoutique($boutique->id)
            ->validee()
            ->whereBetween('vendu_at', $this->bornes($p['debut'], $p['fin']))
            ->selectRaw("(vendu_at AT TIME ZONE 'UTC' AT TIME ZONE {$tz})::date as jour,
                COALESCE(SUM(total - total_retourne), 0) as ca, COUNT(*) as nb")
            ->groupByRaw('1')
            ->get()
            ->keyBy(fn ($r) => (string) $r->jour);

        $jours = [];
        $courant = Carbon::parse($p['du']);
        $dernier = Carbon::parse($p['au']);

        while ($courant->lte($dernier)) {
            $cle = $courant->toDateString();
            $jours[] = [
                'jour' => $cle,
                'chiffre_affaires' => round((float) ($lignes[$cle]->ca ?? 0), 2),
                'nb_ventes' => (int) ($lignes[$cle]->nb ?? 0),
            ];
            $courant->addDay();
        }

        return $jours;
    }

    public function meilleursProduits(Boutique $boutique, array $p, int $limite = 5): array
    {
        $r = self::RATIO;

        return $this->lignesPeriode($boutique->id, $p)
            ->groupBy('l.produit_id')
            ->selectRaw("l.produit_id, MAX(l.produit_nom) as produit_nom,
                SUM({$r} * l.total_ligne) as ca,
                SUM({$r} * l.quantite_base) as quantite_base,
                SUM({$r} * (l.total_ligne - l.quantite_base * l.cout_unitaire)) as benefice")
            ->orderByDesc('ca')
            ->limit($limite)
            ->get()
            ->map(fn ($x) => [
                'produit_id' => $x->produit_id,
                'produit_nom' => $x->produit_nom,
                'chiffre_affaires' => round((float) $x->ca, 2),
                'quantite_base' => round((float) $x->quantite_base, 3),
                'benefice' => round((float) $x->benefice, 2),
            ])->all();
    }

    public function parCategorie(Boutique $boutique, array $p): array
    {
        $r = self::RATIO;

        $lignes = $this->lignesPeriode($boutique->id, $p)
            ->join('produits as pr', 'pr.id', '=', 'l.produit_id')
            ->join('categories as c', 'c.id', '=', 'pr.categorie_id')
            ->groupBy('c.id')
            ->selectRaw("c.id as categorie_id, MAX(c.nom) as categorie, SUM({$r} * l.total_ligne) as ca")
            ->orderByDesc('ca')
            ->get();

        $total = (float) $lignes->sum('ca');

        return $lignes->map(fn ($x) => [
            'categorie_id' => $x->categorie_id,
            'categorie' => $x->categorie,
            'chiffre_affaires' => round((float) $x->ca, 2),
            'part_pourcent' => $total > 0 ? round((float) $x->ca / $total * 100, 1) : 0.0,
        ])->all();
    }

    public function etatStock(Boutique $boutique): array
    {
        $produits = fn () => Produit::pourBoutique($boutique->id)->where('est_actif', true);

        $dettes = Vente::pourBoutique($boutique->id)
            ->empruntsOuverts()
            ->selectRaw('COALESCE(SUM(total - total_retourne - montant_verse), 0) as dette,
                COUNT(DISTINCT COALESCE(client_id::text, lower(client_nom))) as nb_clients')
            ->first();

        return [
            'valeur_stock' => round((float) $produits()
                ->selectRaw('COALESCE(SUM(GREATEST(stock_base, 0) * cout_moyen), 0) as v')->value('v'), 2),
            'nb_produits' => $produits()->count(),
            'nb_stock_bas' => $produits()->enAlerte()->where('stock_base', '>', 0)->count(),
            'nb_epuises' => $produits()->where('stock_base', '<=', 0)->count(),
            'emprunts_a_recevoir' => round((float) $dettes->dette, 2),
            'clients_debiteurs' => (int) $dettes->nb_clients,
            'ventes_a_verifier' => Vente::pourBoutique($boutique->id)->aVerifier()->count(),
            'produits_a_reapprovisionner' => $produits()->enAlerte()
                ->orderBy('stock_base')->limit(20)
                ->get(['id', 'nom', 'unite_base', 'stock_base', 'seuil_alerte'])->all(),
        ];
    }

    // ───────────── Internes

    private function totaux(string $boutiqueId, Carbon $debut, Carbon $fin): array
    {
        $bornes = $this->bornes($debut, $fin);

        $v = Vente::pourBoutique($boutiqueId)
            ->validee()
            ->whereBetween('vendu_at', $bornes)
            ->selectRaw("COUNT(*) as nb,
                COALESCE(SUM(total - total_retourne), 0) as ca,
                COALESCE(SUM(CASE WHEN est_emprunt THEN total - total_retourne ELSE 0 END), 0) as credit,
                COALESCE(SUM(CASE WHEN NOT est_emprunt AND mode_paiement = 'mobile' THEN total - total_retourne ELSE 0 END), 0) as mobile,
                COALESCE(SUM(CASE WHEN NOT est_emprunt AND mode_paiement = 'especes' THEN total - total_retourne ELSE 0 END), 0) as especes,
                COALESCE(SUM(CASE WHEN est_emprunt THEN GREATEST(total - total_retourne - montant_verse, 0) ELSE 0 END), 0) as reste")
            ->first();

        $r = self::RATIO;
        $b = DB::table('lignes_vente as l')
            ->join('ventes as v', 'v.id', '=', 'l.vente_id')
            ->where('v.boutique_id', $boutiqueId)
            ->where('v.statut', Vente::STATUT_VALIDEE)
            ->whereBetween('v.vendu_at', $bornes)
            ->selectRaw("COALESCE(SUM({$r} * (l.total_ligne - l.quantite_base * l.cout_unitaire)), 0) as benefice,
                COUNT(*) FILTER (WHERE l.cout_unitaire <= 0) as sans_cout")
            ->first();

        return [
            'nb' => (int) $v->nb,
            'ca' => round((float) $v->ca, 2),
            'credit' => round((float) $v->credit, 2),
            'mobile' => round((float) $v->mobile, 2),
            'especes' => round((float) $v->especes, 2),
            'reste' => round((float) $v->reste, 2),
            'benefice' => round((float) $b->benefice, 2),
            'sans_cout' => (int) $b->sans_cout,
        ];
    }

    private function lignesPeriode(string $boutiqueId, array $p)
    {
        return DB::table('lignes_vente as l')
            ->join('ventes as v', 'v.id', '=', 'l.vente_id')
            ->where('v.boutique_id', $boutiqueId)
            ->where('v.statut', Vente::STATUT_VALIDEE)
            ->whereBetween('v.vendu_at', $this->bornes($p['debut'], $p['fin']));
    }

    private function bornes(Carbon $debut, Carbon $fin): array
    {
        return [$debut->format('Y-m-d H:i:s'), $fin->format('Y-m-d H:i:s')];
    }

    private function evolution(float $actuel, float $precedent): ?float
    {
        return $precedent > 0 ? round(($actuel - $precedent) / $precedent * 100, 1) : null;
    }
}
