<?php

namespace App\Services;

use App\Exceptions\ErreurMetier;
use App\Models\Boutique;
use App\Models\Boutiquier;
use App\Models\Categorie;
use App\Models\Client;
use App\Models\LigneRetour;
use App\Models\LigneVente;
use App\Models\MouvementStock;
use App\Models\OperationSync;
use App\Models\Produit;
use App\Models\Retour;
use App\Models\UniteVente;
use App\Models\Vente;
use App\Models\Versement;
use App\Support\Dates;
use App\Support\Telephone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Synchronisation avec l'application mobile (mode hors connexion).
 *
 * PUSH : l'application envoie ses opérations dans l'ordre. Chaque opération a un UUID :
 *        rejouée, elle renvoie son résultat sans être retraitée. Les échecs sont PARTIELS
 *        (une opération rejetée n'empêche pas les suivantes).
 * PULL : l'application récupère tout ce qui a changé depuis son curseur (version_serveur).
 */
class SyncService
{
    public const TYPES = ['client', 'vente', 'versement', 'retour', 'annulation', 'entree_stock', 'deterioration'];

    /** table => [modèle, suppression douce ?] */
    private const TABLES = [
        'categories' => [Categorie::class, true],
        'produits' => [Produit::class, true],
        'unites_vente' => [UniteVente::class, true],
        'clients' => [Client::class, true],
        'mouvements_stock' => [MouvementStock::class, false],
        'ventes' => [Vente::class, false],
        'lignes_vente' => [LigneVente::class, false],
        'versements' => [Versement::class, false],
        'retours' => [Retour::class, false],
        'lignes_retour' => [LigneRetour::class, false],
    ];

    public function __construct(
        private VenteService $ventes,
        private RetourService $retours,
        private EmpruntService $emprunts,
        private StockService $stock,
    ) {
    }

    // ═════════════ PUSH ═════════════

    public function push(Boutiquier $b, array $operations, ?string $appareil): array
    {
        $resultats = [];

        foreach ($operations as $op) {
            $resultats[] = $this->traiter($b, $op, $appareil);
        }

        return $resultats;
    }

    private function traiter(Boutiquier $b, array $op, ?string $appareil): array
    {
        $id = $op['id'];

        if ($deja = OperationSync::find($id)) {
            return [
                'id' => $id,
                'statut' => $deja->statut === OperationSync::STATUT_APPLIQUEE ? OperationSync::STATUT_DEJA_RECUE : $deja->statut,
                'code' => $deja->code_erreur,
                'resultat' => $deja->reponse,
            ];
        }

        try {
            $reponse = DB::transaction(function () use ($b, $op, $appareil) {
                $reponse = $this->executer($b, $op['type'], $op['data'] ?? []);
                $this->journaliser($b, $op, $appareil, OperationSync::STATUT_APPLIQUEE, null, $reponse);

                return $reponse;
            });

            return ['id' => $id, 'statut' => OperationSync::STATUT_APPLIQUEE, 'resultat' => $reponse];
        } catch (ValidationException $e) {
            $this->journaliserSansEchec($b, $op, $appareil, 'VALIDATION', ['erreurs' => $e->errors()]);

            return ['id' => $id, 'statut' => OperationSync::STATUT_REJETEE, 'code' => 'VALIDATION', 'erreurs' => $e->errors()];
        } catch (ErreurMetier $e) {
            $this->journaliserSansEchec($b, $op, $appareil, $e->codeErreur, ['message' => $e->getMessage(), 'details' => $e->details]);

            return ['id' => $id, 'statut' => OperationSync::STATUT_REJETEE, 'code' => $e->codeErreur, 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            // Erreur technique : non journalisée, l'application réessaiera plus tard.
            report($e);

            return ['id' => $id, 'statut' => 'erreur', 'code' => 'ERREUR_SERVEUR'];
        }
    }

    private function executer(Boutiquier $b, string $type, array $data): array
    {
        return match ($type) {
            'client' => $this->client($b, $data),
            'vente' => $this->vente($b, $data),
            'versement' => $this->versement($b, $data),
            'retour' => $this->retour($b, $data),
            'annulation' => $this->annulation($b, $data),
            'entree_stock' => $this->entreeStock($b, $data),
            'deterioration' => $this->deterioration($b, $data),
            default => throw new ErreurMetier('TYPE_INCONNU', "Type d'opération inconnu : {$type}."),
        };
    }

    // ───────────── Handlers

    private function client(Boutiquier $b, array $data): array
    {
        $d = Validator::make($data, [
            'id' => 'required|uuid',
            'nom' => 'required|string|max:150',
            'telephone' => 'nullable|string|max:30',
        ])->validate();

        if (! Client::withTrashed()->find($d['id'])) {
            (new Client())->forceFill([
                'id' => $d['id'],
                'boutique_id' => $b->boutique_id,
                'nom' => trim($d['nom']),
                'telephone' => Telephone::normaliser($d['telephone'] ?? null),
            ])->save();
        }

        return ['client_id' => $d['id']];
    }

    private function vente(Boutiquier $b, array $data): array
    {
        $d = Validator::make($data, ['id' => 'required|uuid'] + VenteService::REGLES)->validate();

        $vente = $this->ventes->enregistrer($b, $d, horsLigne: true);

        return [
            'vente_id' => $vente->id,
            'total' => (float) $vente->total,
            'a_verifier' => (bool) $vente->a_verifier,
            'lignes' => $vente->lignes->map(fn ($l) => [
                'id' => $l->id,
                'total_ligne' => (float) $l->total_ligne,
                'cout_unitaire' => (float) $l->cout_unitaire,
            ])->all(),
        ];
    }

    private function versement(Boutiquier $b, array $data): array
    {
        $d = Validator::make($data, ['vente_id' => 'required|uuid'] + EmpruntService::REGLES)->validate();

        $r = $this->emprunts->verser($b, $d['vente_id'], (float) $d['montant'], $d['mode'], [
            'id' => $d['id'] ?? null,
            'verse_at' => $d['verse_at'] ?? null,
        ]);

        return [
            'versement_id' => $r['versement']->id,
            'applique' => $r['applique'],
            'dette' => $r['vente']?->dette,
        ];
    }

    private function retour(Boutiquier $b, array $data): array
    {
        $d = Validator::make($data, ['vente_id' => 'required|uuid'] + RetourService::REGLES)->validate();

        return $this->resumeRetour($this->retours->retourner($b, $d['vente_id'], $d));
    }

    private function annulation(Boutiquier $b, array $data): array
    {
        $d = Validator::make($data, ['vente_id' => 'required|uuid'] + RetourService::REGLES_ANNULATION)->validate();

        return $this->resumeRetour($this->retours->annuler($b, $d['vente_id'], $d));
    }

    private function resumeRetour(Retour $r): array
    {
        return [
            'retour_id' => $r->id,
            'montant_total' => (float) $r->montant_total,
            'montant_deduit_dette' => (float) $r->montant_deduit_dette,
            'montant_rembourse' => (float) $r->montant_rembourse,
        ];
    }

    private function entreeStock(Boutiquier $b, array $data): array
    {
        $d = Validator::make($data, ['produit_id' => 'required|uuid'] + StockService::REGLES_ENTREE)->validate();
        $m = $this->stock->entreeParUnite($b, $d['produit_id'], $d);

        return ['mouvement_id' => $m->id, 'stock_apres' => (float) $m->apres, 'cout_moyen' => (float) $m->cout_moyen_apres];
    }

    private function deterioration(Boutiquier $b, array $data): array
    {
        $d = Validator::make($data, ['produit_id' => 'required|uuid'] + StockService::REGLES_DETERIORATION)->validate();
        $m = $this->stock->deteriorationParUnite($b, $d['produit_id'], $d);

        return ['mouvement_id' => $m->id, 'stock_apres' => (float) $m->apres];
    }

    // ───────────── Journal d'idempotence

    private function journaliser(Boutiquier $b, array $op, ?string $appareil, string $statut, ?string $code, ?array $reponse): void
    {
        (new OperationSync())->forceFill([
            'id' => $op['id'],
            'boutique_id' => $b->boutique_id,
            'boutiquier_id' => $b->id,
            'appareil' => $appareil,
            'type' => $op['type'],
            'statut' => $statut,
            'code_erreur' => $code,
            'reponse' => $reponse,
            'occurred_at' => Dates::utc($op['occurred_at'] ?? null),
            'recu_at' => now(),
        ])->save();
    }

    private function journaliserSansEchec(Boutiquier $b, array $op, ?string $appareil, string $code, array $reponse): void
    {
        try {
            $this->journaliser($b, $op, $appareil, OperationSync::STATUT_REJETEE, $code, $reponse);
        } catch (Throwable) {
            // Le rejet est quand même renvoyé à l'application.
        }
    }

    // ═════════════ PULL ═════════════

    /**
     * Renvoie tout ce qui a changé depuis $depuis (version_serveur), toutes tables confondues.
     * Les lignes supprimées (suppression douce) sont incluses avec deleted_at.
     *
     * Si une table est tronquée par la limite, le curseur est plafonné pour ne rien sauter
     * et a_suite vaut true : l'application doit rappeler avec le nouveau curseur.
     * Conseil côté application : rappeler avec (curseur - 50) pour absorber les transactions
     * validées en retard ; les mises à jour (upsert) sont idempotentes.
     */
    public function pull(Boutiquier $b, int $depuis, int $limite): array
    {
        $limite = max(1, min($limite, 500));
        $resultats = [];
        $plafonds = [];

        foreach (self::TABLES as $nom => [$classe, $suppressionDouce]) {
            $q = $classe::query()
                ->where('version_serveur', '>', $depuis)
                ->orderBy('version_serveur')
                ->limit($limite + 1);

            if ($suppressionDouce) {
                $q->withTrashed();
            }

            $lignes = $q->get();

            if ($lignes->count() > $limite) {
                $lignes = $lignes->take($limite);
                $plafonds[] = (int) $lignes->last()->version_serveur;
            }

            $resultats[$nom] = $lignes;
        }

        $plafond = $plafonds ? min($plafonds) : null;
        $curseur = $depuis;
        $donnees = [];

        foreach ($resultats as $nom => $lignes) {
            if ($plafond !== null) {
                $lignes = $lignes->filter(fn ($l) => (int) $l->version_serveur <= $plafond);
            }

            $curseur = max($curseur, (int) ($lignes->max('version_serveur') ?? $curseur));
            $donnees[$nom] = $lignes->values()->toArray();
        }

        $boutique = Boutique::find($b->boutique_id);
        $abonnement = $boutique->abonnementCourant()->with('plan')->first();

        return [
            'curseur' => $curseur,
            'a_suite' => $plafond !== null,
            'serveur_at' => now()->toIso8601String(),
            'acces' => [
                'boutique_statut' => $boutique->statut,
                'abonnement_fin' => $abonnement?->fin_at?->toDateString(),
                'jours_grace' => $abonnement?->plan?->jours_grace ?? 0,
            ],
            'donnees' => $donnees,
        ];
    }
}
