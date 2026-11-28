<?php

namespace App\Services;

use App\Exceptions\ErreurMetier;
use App\Models\Boutiquier;
use App\Models\Client;
use App\Models\LigneVente;
use App\Models\UniteVente;
use App\Models\Vente;
use App\Models\Versement;
use App\Support\Dates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VenteService
{
    public const REGLES = [
        'id' => 'sometimes|uuid',
        'client_id' => 'nullable|uuid',
        'client_nom' => 'nullable|string|max:150',
        'mode_paiement' => 'required|in:especes,mobile',
        'est_emprunt' => 'sometimes|boolean',
        'montant_verse' => 'nullable|numeric|min:0',
        'vendu_at' => 'nullable|date',
        'lignes' => 'required|array|min:1|max:50',
        'lignes.*.id' => 'sometimes|uuid',
        'lignes.*.produit_id' => 'required|uuid',
        'lignes.*.unite_id' => 'required|uuid',
        'lignes.*.quantite' => 'required|numeric|gt:0',
        'lignes.*.prix_unitaire' => 'nullable|numeric|min:0',
    ];

    public function __construct(private StockService $stock)
    {
    }

    /**
     * Enregistre une vente. Les totaux sont TOUJOURS recalculés ici (jamais repris de l'application).
     *
     * @param bool $horsLigne true pour une vente faite hors connexion puis synchronisée :
     *                        la marchandise est déjà partie, la vente est acceptée même si le stock
     *                        central est insuffisant et marquée « à vérifier ».
     */
    public function enregistrer(Boutiquier $boutiquier, array $d, bool $horsLigne = false): Vente
    {
        return DB::transaction(function () use ($boutiquier, $d, $horsLigne) {
            $venteId = $d['id'] ?? (string) Str::uuid();

            if ($existante = Vente::find($venteId)) {
                return $existante->load('lignes', 'versements'); // idempotence
            }

            $boutiqueId = $boutiquier->boutique_id;
            $venduAt = Dates::utc($d['vendu_at'] ?? null);
            $estEmprunt = filter_var($d['est_emprunt'] ?? false, FILTER_VALIDATE_BOOLEAN);

            // ── 1. Client
            $client = null;
            $clientNom = trim((string) ($d['client_nom'] ?? ''));

            if (! empty($d['client_id'])) {
                $client = Client::find($d['client_id'])
                    ?? throw new ErreurMetier('CLIENT_INTROUVABLE', 'Client introuvable.', 422);
                $clientNom = $client->nom;
            } elseif ($estEmprunt) {
                if ($clientNom === '') {
                    throw new ErreurMetier('CLIENT_REQUIS', 'Entrez le nom du client pour un emprunt.');
                }
                $client = Client::query()->whereRaw('lower(nom) = ?', [mb_strtolower($clientNom)])->first()
                    ?? $this->creerClient($boutiqueId, $clientNom);
            }

            $clientNom = $clientNom !== '' ? $clientNom : 'Client anonyme';

            // ── 2. Produits verrouillés dans un ordre fixe (évite les blocages entre deux ventes simultanées)
            $produits = [];
            foreach (collect($d['lignes'])->pluck('produit_id')->unique()->sort()->values() as $pid) {
                $produits[$pid] = $this->stock->verrouiller($pid);
            }

            // ── 3. Lignes : tout est recalculé côté serveur
            $lignes = [];
            foreach ($d['lignes'] as $l) {
                $produit = $produits[$l['produit_id']];
                $unite = UniteVente::withTrashed()
                    ->where('produit_id', $produit->id)
                    ->find($l['unite_id'])
                    ?? throw new ErreurMetier('UNITE_INTROUVABLE', "Unité de vente introuvable pour « {$produit->nom} ».");

                $quantite = round((float) $l['quantite'], 3);
                $base = round($quantite * (float) $unite->facteur, 3);
                $prixNormal = (float) $unite->prix;
                $prix = isset($l['prix_unitaire']) ? (float) $l['prix_unitaire'] : $prixNormal;

                if ($quantite <= 0 || $base <= 0) {
                    throw new ErreurMetier('QUANTITE_INVALIDE', "Quantité invalide pour « {$produit->nom} ».");
                }

                $lignes[] = [
                    'id' => $l['id'] ?? (string) Str::uuid(),
                    'produit' => $produit,
                    'unite' => $unite,
                    'quantite' => $quantite,
                    'base' => $base,
                    'prix_normal' => $prixNormal,
                    'prix' => $prix,
                    'total' => round($quantite * $prix, 2),
                ];
            }

            // ── 4. Contrôle du stock (agrégé par produit)
            $manques = [];
            foreach (collect($lignes)->groupBy(fn ($l) => $l['produit']->id) as $pid => $groupe) {
                if ((float) $produits[$pid]->stock_base - $groupe->sum('base') < -0.0005) {
                    $manques[] = $produits[$pid]->nom;
                }
            }

            if ($manques && ! $horsLigne) {
                throw new ErreurMetier('STOCK_INSUFFISANT', 'Stock insuffisant : ' . implode(', ', $manques), 422, ['produits' => $manques]);
            }

            // ── 5. Montants
            $total = round(array_sum(array_column($lignes, 'total')), 2);

            if ($total <= 0) {
                throw new ErreurMetier('TOTAL_INVALIDE', 'Le total de la vente doit être supérieur à zéro.');
            }

            $verse = $estEmprunt ? round((float) ($d['montant_verse'] ?? 0), 2) : $total;

            if ($estEmprunt && ($verse < 0 || $verse >= $total)) {
                throw new ErreurMetier('ACOMPTE_INVALIDE', 'Le montant versé doit être inférieur au total : décochez « Emprunt » si tout est payé.');
            }

            // ── 6. Écriture
            $vente = (new Vente())->forceFill([
                'id' => $venteId,
                'boutique_id' => $boutiqueId,
                'boutiquier_id' => $boutiquier->id,
                'client_id' => $client?->id,
                'client_nom' => $clientNom,
                'mode_paiement' => $d['mode_paiement'],
                'total' => $total,
                'est_emprunt' => $estEmprunt,
                'montant_verse' => $verse,
                'total_retourne' => 0,
                'statut' => Vente::STATUT_VALIDEE,
                'a_verifier' => (bool) $manques,
                'motif_verification' => $manques ? 'Stock insuffisant à la synchronisation : ' . implode(', ', $manques) : null,
                'vendu_at' => $venduAt,
                'recu_at' => now(),
            ]);
            $vente->save();

            foreach ($lignes as $l) {
                $mouvement = $this->stock->sortieVente($l['produit']->id, $l['base'], [
                    'boutiquier_id' => $boutiquier->id,
                    'libelle' => StockService::formatQte($l['quantite']) . ' ' . $l['unite']->nom,
                    'note' => $clientNom,
                    'occurred_at' => $venduAt,
                    'autoriser_negatif' => $horsLigne,
                ]);

                (new LigneVente())->forceFill([
                    'id' => $l['id'],
                    'boutique_id' => $boutiqueId,
                    'vente_id' => $vente->id,
                    'produit_id' => $l['produit']->id,
                    'produit_nom' => $l['produit']->nom,
                    'unite_nom' => $l['unite']->nom,
                    'facteur' => $l['unite']->facteur,
                    'quantite' => $l['quantite'],
                    'quantite_base' => $l['base'],
                    'prix_normal' => $l['prix_normal'],
                    'prix_unitaire' => $l['prix'],
                    'total_ligne' => $l['total'],
                    'cout_unitaire' => $mouvement->cout_unitaire, // coût moyen figé à cet instant
                    'quantite_retournee' => 0,
                    'mouvement_stock_id' => $mouvement->id,
                ])->save();
            }

            if ($estEmprunt && $verse > 0) {
                (new Versement())->forceFill([
                    'id' => (string) Str::uuid(),
                    'boutique_id' => $boutiqueId,
                    'vente_id' => $vente->id,
                    'boutiquier_id' => $boutiquier->id,
                    'montant' => $verse,
                    'mode' => $d['mode_paiement'],
                    'est_acompte' => true,
                    'verse_at' => $venduAt,
                    'recu_at' => now(),
                ])->save();
            }

            return $vente->load('lignes', 'versements');
        });
    }

    private function creerClient(string $boutiqueId, string $nom): Client
    {
        $client = (new Client())->forceFill([
            'id' => (string) Str::uuid(),
            'boutique_id' => $boutiqueId,
            'nom' => $nom,
        ]);
        $client->save();

        return $client;
    }
}
