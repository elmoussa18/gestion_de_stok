<?php

namespace App\Http\Controllers\Boutiquier;

use App\Exceptions\ErreurMetier;
use App\Http\Controllers\Controller;
use App\Models\Categorie;
use App\Models\Produit;
use App\Models\UniteVente;
use App\Support\Photos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Création et modification des produits : EN LIGNE uniquement (pas de synchronisation hors connexion),
 * ce qui évite les conflits de prix entre appareils.
 * Le stock ne se modifie jamais ici : il passe par StockController.
 */
class ProduitController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Produit::query()->with(['unites', 'categorie:id,nom'])->orderBy('nom');

        if ($id = $request->query('categorie_id')) {
            $q->where('categorie_id', $id);
        }
        if ($terme = trim((string) $request->query('q'))) {
            $q->where('nom', 'ilike', "%{$terme}%");
        }
        if ($request->boolean('alerte')) {
            $q->enAlerte();
        }
        if ($request->has('actif')) {
            $q->where('est_actif', $request->boolean('actif'));
        }

        return response()->json($q->paginate(min((int) $request->query('par_page', 50), 200)));
    }

    public function show(Produit $produit): JsonResponse
    {
        return response()->json($produit->load('unites', 'categorie:id,nom'));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => 'sometimes|uuid',
            'categorie_id' => 'required|uuid',
            'nom' => 'required|string|max:150',
            'unite_base' => ['required', Rule::in(Produit::UNITES_BASE)],
            'prix_base' => 'required|numeric|min:0',
            'seuil_alerte' => 'nullable|numeric|min:0',
            ...$this->reglesUnites(true),
        ]);

        $this->verifierCategorie($data['categorie_id']);
        $this->verifierUnites($data['unites'], $data['unite_defaut_index'] ?? 0);

        $produit = DB::transaction(function () use ($data) {
            $produit = Produit::create([
                'id' => $data['id'] ?? (string) Str::uuid(),
                'categorie_id' => $data['categorie_id'],
                'nom' => trim($data['nom']),
                'unite_base' => $data['unite_base'],
                'prix_base' => $data['prix_base'],
                'seuil_alerte' => $data['seuil_alerte'] ?? 0,
            ]);

            $this->synchroniserUnites($produit, $data['unites'], $data['unite_defaut_index'] ?? 0);

            return $produit;
        });

        return response()->json($produit->load('unites', 'categorie:id,nom'), 201);
    }

    public function update(Request $request, Produit $produit): JsonResponse
    {
        $data = $request->validate([
            'categorie_id' => 'sometimes|uuid',
            'nom' => 'sometimes|string|max:150',
            'unite_base' => 'prohibited', // non modifiable : le stock est déjà compté dans cette unité
            'prix_base' => 'sometimes|numeric|min:0',
            'seuil_alerte' => 'nullable|numeric|min:0',
            'est_actif' => 'sometimes|boolean',
            ...$this->reglesUnites(false),
        ]);

        if (isset($data['categorie_id'])) {
            $this->verifierCategorie($data['categorie_id']);
        }
        if (isset($data['unites'])) {
            $this->verifierUnites($data['unites'], $data['unite_defaut_index'] ?? 0);
        }

        DB::transaction(function () use ($produit, $data) {
            $champs = collect($data)->only(['categorie_id', 'nom', 'prix_base', 'est_actif'])->all();

            if (isset($champs['nom'])) {
                $champs['nom'] = trim($champs['nom']);
            }
            if (array_key_exists('seuil_alerte', $data)) {
                $champs['seuil_alerte'] = $data['seuil_alerte'] ?? 0;
            }

            $produit->update($champs);

            if (isset($data['unites'])) {
                $this->synchroniserUnites($produit, $data['unites'], $data['unite_defaut_index'] ?? 0);
            }
        });

        return response()->json($produit->fresh(['unites', 'categorie:id,nom']));
    }

    /** Suppression douce : l'historique des ventes et du stock est conservé. */
    public function destroy(Produit $produit): JsonResponse
    {
        $produit->delete();

        return response()->json(['message' => 'Produit supprimé.']);
    }

    public function photo(Request $request, Produit $produit): JsonResponse
    {
        $request->validate(['photo' => Photos::REGLE]);

        $produit->remplacerPhoto(Photos::stocker($request->file('photo'), "boutiques/{$produit->boutique_id}/produits"));

        return response()->json($produit->fresh());
    }

    public function supprimerPhoto(Produit $produit): JsonResponse
    {
        $produit->remplacerPhoto(null);

        return response()->json($produit->fresh());
    }

    // ───────────── Unités de vente

    private function reglesUnites(bool $obligatoire): array
    {
        return [
            'unites' => ($obligatoire ? 'required' : 'sometimes') . '|array|min:1|max:10',
            'unites.*.id' => 'sometimes|uuid',
            'unites.*.nom' => 'required|string|max:50',
            'unites.*.facteur' => 'required|numeric|gt:0', // ex : rouleau de 20 m = 20
            'unites.*.prix' => 'required|numeric|min:0',
            'unites.*.pas' => 'nullable|numeric|gt:0',
            'unites.*.quantite_defaut' => 'nullable|numeric|gt:0',
            'unite_defaut_index' => 'nullable|integer|min:0',
        ];
    }

    private function verifierUnites(array $unites, int $indexDefaut): void
    {
        $noms = array_map(fn ($u) => mb_strtolower(trim($u['nom'])), $unites);

        if (count($noms) !== count(array_unique($noms))) {
            throw new ErreurMetier('UNITES_EN_DOUBLE', 'Deux unités de vente ont le même nom.');
        }

        if ($indexDefaut >= count($unites)) {
            throw new ErreurMetier('UNITE_DEFAUT_INVALIDE', 'L’unité par défaut n’existe pas.');
        }
    }

    private function verifierCategorie(string $id): void
    {
        if (! Categorie::find($id)) {
            throw new ErreurMetier('CATEGORIE_INTROUVABLE', 'Catégorie introuvable.');
        }
    }

    /** Crée, met à jour ou retire les unités pour qu'elles correspondent à la liste reçue. */
    private function synchroniserUnites(Produit $produit, array $unites, int $indexDefaut): void
    {
        $existantes = UniteVente::withTrashed()->where('produit_id', $produit->id)->get()->keyBy('id');
        $gardees = [];
        $defautId = null;

        foreach (array_values($unites) as $i => $u) {
            $attributs = [
                'nom' => trim($u['nom']),
                'facteur' => $u['facteur'],
                'prix' => $u['prix'],
                'pas' => $u['pas'] ?? 1,
                'quantite_defaut' => $u['quantite_defaut'] ?? 1,
                'ordre' => $i,
            ];

            if (! empty($u['id']) && $existantes->has($u['id'])) {
                $unite = $existantes[$u['id']];
                if ($unite->trashed()) {
                    $unite->restore();
                }
                $unite->update($attributs);
            } else {
                $unite = UniteVente::create($attributs + [
                    'id' => $u['id'] ?? (string) Str::uuid(),
                    'produit_id' => $produit->id,
                ]);
            }

            $gardees[] = $unite->id;

            if ($i === $indexDefaut) {
                $defautId = $unite->id;
            }
        }

        UniteVente::where('produit_id', $produit->id)->whereNotIn('id', $gardees)->delete();

        $produit->forceFill(['unite_defaut_id' => $defautId ?? $gardees[0]])->save();
    }
}
