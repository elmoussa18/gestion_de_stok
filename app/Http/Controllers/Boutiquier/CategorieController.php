<?php

namespace App\Http\Controllers\Boutiquier;

use App\Exceptions\ErreurMetier;
use App\Http\Controllers\Controller;
use App\Models\Categorie;
use App\Models\Produit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CategorieController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(
            Categorie::query()->withCount('produits')->orderBy('ordre')->orderBy('nom')->get()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => 'sometimes|uuid',
            'nom' => 'required|string|max:100',
            'ordre' => 'nullable|integer|min:0',
        ]);

        $this->verifierNomLibre($data['nom']);
        $data['nom'] = trim($data['nom']);
        $data['ordre'] ??= 0;

        return response()->json(Categorie::create($data), 201);
    }

    public function update(Request $request, Categorie $categorie): JsonResponse
    {
        $data = $request->validate([
            'nom' => 'sometimes|string|max:100',
            'ordre' => 'nullable|integer|min:0',
        ]);

        if (isset($data['nom'])) {
            $this->verifierNomLibre($data['nom'], $categorie->id);
            $data['nom'] = trim($data['nom']);
        }

        if (array_key_exists('ordre', $data)) {
            $data['ordre'] ??= 0;
        }

        $categorie->update($data);

        return response()->json($categorie->fresh());
    }

    /** Les produits d'une catégorie supprimée passent dans « Divers » (qui ne peut pas être supprimée tant qu'elle contient des produits). */
    public function destroy(Categorie $categorie): JsonResponse
    {
        DB::transaction(function () use ($categorie) {
            $nb = Produit::withTrashed()->where('categorie_id', $categorie->id)->count();

            if ($nb > 0) {
                if (mb_strtolower($categorie->nom) === 'divers') {
                    throw new ErreurMetier('CATEGORIE_NON_VIDE', "« Divers » contient encore {$nb} produit(s).");
                }

                $divers = Categorie::whereRaw('lower(nom) = ?', ['divers'])->first()
                    ?? Categorie::create(['nom' => 'Divers', 'ordre' => 999]);

                Produit::withTrashed()->where('categorie_id', $categorie->id)->update(['categorie_id' => $divers->id]);
            }

            $categorie->delete();
        });

        return response()->json(['message' => 'Catégorie supprimée.']);
    }

    private function verifierNomLibre(string $nom, ?string $sauf = null): void
    {
        $existe = Categorie::query()
            ->whereRaw('lower(nom) = ?', [mb_strtolower(trim($nom))])
            ->when($sauf, fn ($q) => $q->where('id', '!=', $sauf))
            ->exists();

        if ($existe) {
            throw new ErreurMetier('CATEGORIE_EXISTE', 'Cette catégorie existe déjà.');
        }
    }
}
