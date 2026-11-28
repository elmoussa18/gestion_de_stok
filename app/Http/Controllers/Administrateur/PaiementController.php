<?php

namespace App\Http\Controllers\Administrateur;

use App\Exceptions\ErreurMetier;
use App\Http\Controllers\Controller;
use App\Models\Abonnement;
use App\Models\Boutique;
use App\Models\JournalAudit;
use App\Models\Paiement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaiementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Paiement::query()->with(['boutique:id,nom', 'enregistrePar:id,nom'])->orderByDesc('paye_at');

        if ($id = $request->query('boutique_id')) {
            $q->where('boutique_id', $id);
        }
        if ($type = $request->query('type')) {
            $q->where('type', $type);
        }
        if ($du = $request->query('du')) {
            $q->whereDate('paye_at', '>=', $du);
        }
        if ($au = $request->query('au')) {
            $q->whereDate('paye_at', '<=', $au);
        }

        return response()->json($q->paginate(30));
    }

    /**
     * Encaisse un paiement. Une boutique « en attente » devient « active » dès qu'elle a
     * payé ses frais d'inscription ET qu'un abonnement actif existe.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'boutique_id' => 'required|uuid|exists:boutiques,id',
            'abonnement_id' => 'nullable|uuid|exists:abonnements,id',
            'type' => 'required|in:inscription,abonnement',
            'montant' => 'required|numeric|gt:0',
            'mode' => 'required|in:especes,mobile,virement',
            'reference' => 'nullable|string|max:100',
            'paye_at' => 'nullable|date',
            'note' => 'nullable|string|max:500',
        ]);

        if (! empty($data['abonnement_id'])
            && ! Abonnement::where('id', $data['abonnement_id'])->where('boutique_id', $data['boutique_id'])->exists()) {
            throw new ErreurMetier('ABONNEMENT_AUTRE_BOUTIQUE', 'Cet abonnement n’appartient pas à cette boutique.');
        }

        $admin = $request->user('administrateur');

        // "paye_at": null envoyé explicitement ne doit pas écraser la valeur par défaut.
        $data['paye_at'] = $data['paye_at'] ?? now();

        $paiement = DB::transaction(function () use ($data, $admin) {
            $paiement = Paiement::create($data + [
                'numero_facture' => $this->numeroFacture(),
                'enregistre_par' => $admin->id,
            ]);

            $boutique = Boutique::find($data['boutique_id']);

            if ($boutique->statut === Boutique::STATUT_EN_ATTENTE
                && Paiement::where('boutique_id', $boutique->id)->where('type', Paiement::TYPE_INSCRIPTION)->exists()
                && Abonnement::where('boutique_id', $boutique->id)->actif()->exists()) {
                $boutique->activer();
                JournalAudit::enregistrer($admin, 'boutique.activee', $boutique, ['statut' => 'en_attente'], ['statut' => 'active'], $boutique->id);
            }

            JournalAudit::enregistrer($admin, 'paiement.enregistre', $paiement, null, $paiement->only(['type', 'montant', 'mode']), $boutique->id);

            return $paiement;
        });

        return response()->json($paiement->load('boutique:id,nom,statut'), 201);
    }

    /** Données de la facture (le PDF pourra être généré à partir de ces informations). */
    public function show(Paiement $paiement): JsonResponse
    {
        return response()->json($paiement->load([
            'boutique:id,nom,gerant,telephone,adresse',
            'abonnement.plan:id,nom',
            'enregistrePar:id,nom',
        ]));
    }

    private function numeroFacture(): string
    {
        do {
            $numero = 'FAC-' . now()->format('Ym') . '-' . Str::upper(Str::random(6));
        } while (Paiement::where('numero_facture', $numero)->exists());

        return $numero;
    }
}
