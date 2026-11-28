<?php

namespace App\Services;

use App\Exceptions\ErreurMetier;
use App\Models\Boutiquier;
use App\Models\Client;
use App\Models\Vente;
use App\Models\Versement;
use App\Support\Dates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EmpruntService
{
    public const REGLES = [
        'id' => 'sometimes|uuid',
        'montant' => 'required|numeric|gt:0',
        'mode' => 'required|in:especes,mobile',
        'verse_at' => 'nullable|date',
    ];

    /**
     * Versement sur un emprunt précis. Le montant est plafonné à la dette restante.
     *
     * @return array{versement: Versement, applique: float, vente: Vente}
     */
    public function verser(Boutiquier $b, string $venteId, float $montant, string $mode, array $o = []): array
    {
        return DB::transaction(function () use ($b, $venteId, $montant, $mode, $o) {
            if (! empty($o['id']) && ($existant = Versement::find($o['id']))) {
                return [
                    'versement' => $existant,
                    'applique' => (float) $existant->montant,
                    'vente' => Vente::find($existant->vente_id),
                ];
            }

            $vente = Vente::query()->lockForUpdate()->find($venteId)
                ?? throw new ErreurMetier('VENTE_INTROUVABLE', 'Vente introuvable.', 404);

            if (! $vente->est_emprunt || $vente->estAnnulee()) {
                throw new ErreurMetier('PAS_UN_EMPRUNT', 'Cette vente n’est pas un emprunt en cours.');
            }

            $dette = $vente->dette;

            if ($dette <= 0) {
                throw new ErreurMetier('EMPRUNT_SOLDE', 'Cet emprunt est déjà soldé.');
            }

            $applique = min(round($montant, 2), $dette);

            $versement = (new Versement())->forceFill([
                'id' => $o['id'] ?? (string) Str::uuid(),
                'boutique_id' => $vente->boutique_id,
                'vente_id' => $vente->id,
                'boutiquier_id' => $b->id,
                'montant' => $applique,
                'mode' => $mode,
                'est_acompte' => false,
                'verse_at' => Dates::utc($o['verse_at'] ?? null),
                'recu_at' => now(),
            ]);
            $versement->save();

            $vente->forceFill(['montant_verse' => round((float) $vente->montant_verse + $applique, 2)])->save();

            return ['versement' => $versement, 'applique' => $applique, 'vente' => $vente->fresh()];
        });
    }

    /**
     * Versement réparti sur les emprunts d'un client, du plus ancien au plus récent.
     *
     * @return array{applique: float, reste_non_applique: float, versements: array<int, Versement>}
     */
    public function verserClient(Boutiquier $b, Client $client, float $montant, string $mode): array
    {
        return DB::transaction(function () use ($b, $client, $montant, $mode) {
            $ventes = Vente::query()
                ->empruntsOuverts()
                ->where('client_id', $client->id)
                ->orderBy('vendu_at')
                ->lockForUpdate()
                ->get();

            $reste = round($montant, 2);
            $versements = [];

            foreach ($ventes as $vente) {
                if ($reste <= 0) {
                    break;
                }

                $paye = min($reste, $vente->dette);

                if ($paye <= 0) {
                    continue;
                }

                $versements[] = $this->verser($b, $vente->id, $paye, $mode)['versement'];
                $reste = round($reste - $paye, 2);
            }

            return [
                'applique' => round($montant - $reste, 2),
                'reste_non_applique' => $reste,
                'versements' => $versements,
            ];
        });
    }
}
