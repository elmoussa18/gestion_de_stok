<?php

namespace App\Services;

use App\Exceptions\ErreurMetier;
use App\Models\Boutique;
use App\Models\Boutiquier;
use App\Models\JournalAudit;
use App\Models\LigneRetour;
use App\Models\LigneVente;
use App\Models\Retour;
use App\Models\Vente;
use App\Support\Dates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RetourService
{
    public const REGLES = [
        'id' => 'sometimes|uuid',
        'motif' => 'required|in:defectueux,erreur_saisie,client_renonce,autre',
        'note' => 'nullable|string|max:500',
        'mode_remboursement' => 'nullable|in:especes,mobile',
        'retourne_at' => 'nullable|date',
        'lignes' => 'required|array|min:1|max:50',
        'lignes.*.ligne_vente_id' => 'required|uuid',
        'lignes.*.quantite' => 'required|numeric|gt:0',
        'lignes.*.remis_en_stock' => 'sometimes|boolean',
    ];

    public const REGLES_ANNULATION = [
        'id' => 'sometimes|uuid',
        'motif' => 'required|in:defectueux,erreur_saisie,client_renonce,autre',
        'note' => 'nullable|string|max:500',
        'mode_remboursement' => 'nullable|in:especes,mobile',
        'retourne_at' => 'nullable|date',
        'remis_en_stock' => 'sometimes|boolean',
    ];

    public function __construct(private StockService $stock)
    {
    }

    /** Retour partiel : certains articles d'une vente sont rendus. */
    public function retourner(Boutiquier $b, string $venteId, array $d): Retour
    {
        return $this->traiter($b, $venteId, $d, Retour::TYPE_PARTIEL);
    }

    /** Annulation : retour de tout ce qui reste. Refusée si des retours partiels existent déjà. */
    public function annuler(Boutiquier $b, string $venteId, array $d): Retour
    {
        return $this->traiter($b, $venteId, $d, Retour::TYPE_ANNULATION);
    }

    private function traiter(Boutiquier $b, string $venteId, array $d, string $type): Retour
    {
        return DB::transaction(function () use ($b, $venteId, $d, $type) {
            if (! empty($d['id']) && ($existant = Retour::find($d['id']))) {
                return $existant->load('lignes'); // idempotence
            }

            $vente = Vente::query()->lockForUpdate()->find($venteId)
                ?? throw new ErreurMetier('VENTE_INTROUVABLE', 'Vente introuvable.', 404);

            if ($vente->estAnnulee()) {
                throw new ErreurMetier('VENTE_DEJA_ANNULEE', 'Cette vente est déjà annulée.');
            }

            $retourneAt = Dates::utc($d['retourne_at'] ?? null);
            $delai = Boutique::find($vente->boutique_id)?->delai_retour_jours;

            if ($delai !== null && $vente->vendu_at->diffInDays($retourneAt) > $delai) {
                throw new ErreurMetier('DELAI_RETOUR_DEPASSE', "Le délai de retour ({$delai} jours) est dépassé.");
            }

            $lignes = LigneVente::query()
                ->where('vente_id', $vente->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // ── Demandes de retour
            if ($type === Retour::TYPE_ANNULATION) {
                if (Retour::where('vente_id', $vente->id)->exists()) {
                    throw new ErreurMetier('RETOURS_PARTIELS_EXISTANTS', 'Cette vente a déjà des retours partiels : faites un retour pour le reste.');
                }

                $demandes = $lignes->map(fn (LigneVente $l) => [
                    'ligne_vente_id' => $l->id,
                    'quantite' => (float) $l->quantite,
                    'remis_en_stock' => filter_var($d['remis_en_stock'] ?? true, FILTER_VALIDATE_BOOLEAN),
                ])->values()->all();
            } else {
                $demandes = $d['lignes'];

                $ids = array_column($demandes, 'ligne_vente_id');
                if (count($ids) !== count(array_unique($ids))) {
                    throw new ErreurMetier('LIGNE_EN_DOUBLE', 'Une même ligne ne peut apparaître qu’une fois dans un retour.');
                }
            }

            // ── Calcul des lignes de retour
            $retourId = $d['id'] ?? (string) Str::uuid();
            $prepare = [];
            $montantTotal = 0.0;

            foreach ($demandes as $dem) {
                /** @var LigneVente|null $ligne */
                $ligne = $lignes[$dem['ligne_vente_id']] ?? null;

                if (! $ligne) {
                    throw new ErreurMetier('LIGNE_INTROUVABLE', 'Ligne de vente introuvable.');
                }

                $quantite = round((float) $dem['quantite'], 3);
                $reste = $ligne->quantiteRestante();

                if ($quantite <= 0 || $quantite > $reste + 0.0005) {
                    throw new ErreurMetier('QUANTITE_RETOUR_INVALIDE', "Quantité invalide pour « {$ligne->produit_nom} » (reste {$reste}).");
                }

                // Le dernier retour d'une ligne solde exactement son montant (pas d'écart d'arrondi).
                $dejaRendu = (float) LigneRetour::where('ligne_vente_id', $ligne->id)->sum('montant');
                $montant = abs($quantite - $reste) < 0.0005
                    ? round((float) $ligne->total_ligne - $dejaRendu, 2)
                    : round((float) $ligne->total_ligne * $quantite / (float) $ligne->quantite, 2);

                $montantTotal += $montant;
                $prepare[] = [
                    'ligne' => $ligne,
                    'quantite' => $quantite,
                    'base' => round($quantite * (float) $ligne->facteur, 3),
                    'montant' => $montant,
                    'remis_en_stock' => filter_var($dem['remis_en_stock'] ?? true, FILTER_VALIDATE_BOOLEAN),
                ];
            }

            $montantTotal = round($montantTotal, 2);

            if ($montantTotal <= 0) {
                throw new ErreurMetier('MONTANT_RETOUR_INVALIDE', 'Le montant du retour doit être supérieur à zéro.');
            }

            // ── Argent : dette réduite d'abord, le surplus est remboursé au client
            $total = (float) $vente->total;
            $verse = (float) $vente->montant_verse;
            $retourneAvant = (float) $vente->total_retourne;
            $retourneApres = min($total, round($retourneAvant + $montantTotal, 2));

            $detteAvant = max(0.0, round($total - $retourneAvant - $verse, 2));
            $detteApres = max(0.0, round($total - $retourneApres - $verse, 2));
            $deduit = round($detteAvant - $detteApres, 2);
            $rembourse = round($montantTotal - $deduit, 2);

            // ── Écriture
            $retour = (new Retour())->forceFill([
                'id' => $retourId,
                'boutique_id' => $vente->boutique_id,
                'vente_id' => $vente->id,
                'boutiquier_id' => $b->id,
                'type' => $type,
                'motif' => $d['motif'],
                'note' => $d['note'] ?? null,
                'montant_total' => $montantTotal,
                'montant_deduit_dette' => $deduit,
                'montant_rembourse' => $rembourse,
                'mode_remboursement' => $rembourse > 0 ? ($d['mode_remboursement'] ?? 'especes') : null,
                'retourne_at' => $retourneAt,
                'recu_at' => now(),
            ]);
            $retour->save();

            foreach ($prepare as $p) {
                /** @var LigneVente $ligne */
                $ligne = $p['ligne'];
                $mouvementId = null;

                if ($p['remis_en_stock']) {
                    $mouvementId = $this->stock->retourEnStock($ligne->produit_id, $p['base'], (float) $ligne->cout_unitaire, [
                        'boutiquier_id' => $b->id,
                        'libelle' => StockService::formatQte($p['quantite']) . ' ' . $ligne->unite_nom,
                        'note' => 'Retour — ' . $d['motif'],
                        'occurred_at' => $retourneAt,
                    ])->id;
                }

                (new LigneRetour())->forceFill([
                    'id' => (string) Str::uuid(),
                    'boutique_id' => $vente->boutique_id,
                    'retour_id' => $retour->id,
                    'ligne_vente_id' => $ligne->id,
                    'produit_id' => $ligne->produit_id,
                    'quantite' => $p['quantite'],
                    'quantite_base' => $p['base'],
                    'prix_unitaire' => $ligne->prix_unitaire,
                    'montant' => $p['montant'],
                    'cout_unitaire' => $ligne->cout_unitaire,
                    'remis_en_stock' => $p['remis_en_stock'],
                    'mouvement_stock_id' => $mouvementId,
                ])->save();

                $ligne->forceFill([
                    'quantite_retournee' => round((float) $ligne->quantite_retournee + $p['quantite'], 3),
                ])->save();
            }

            $maj = ['total_retourne' => $retourneApres];

            if ($type === Retour::TYPE_ANNULATION) {
                $maj += [
                    'statut' => Vente::STATUT_ANNULEE,
                    'annulee_at' => $retourneAt,
                    'annulee_par' => $b->id,
                    'motif_annulation' => $d['motif'] . (! empty($d['note']) ? ' — ' . $d['note'] : ''),
                ];
            }

            $vente->forceFill($maj)->save();

            JournalAudit::enregistrer(
                $b,
                $type === Retour::TYPE_ANNULATION ? 'vente.annulee' : 'vente.retour',
                $vente,
                ['total_retourne' => $retourneAvant],
                ['total_retourne' => $retourneApres, 'rembourse' => $rembourse, 'deduit_dette' => $deduit],
                $vente->boutique_id,
            );

            return $retour->load('lignes');
        });
    }
}
