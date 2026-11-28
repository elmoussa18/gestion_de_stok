<?php

namespace App\Http\Controllers\Boutiquier;

use App\Http\Controllers\Controller;
use App\Support\Photos;
use App\Support\Telephone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Profil de la boutique (nom, gérant, téléphone, adresse, photo). */
class ProfilController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->boutique($request));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nom' => 'required|string|max:150',
            'gerant' => 'nullable|string|max:150',
            'telephone' => 'nullable|string|max:30',
            'adresse' => 'nullable|string|max:255',
        ]);

        $data['telephone'] = Telephone::normaliser($data['telephone'] ?? null);
        $data['gerant'] ??= $this->boutiquier($request)->nom;

        $boutique = $this->boutique($request);
        $boutique->update($data);

        return response()->json($boutique->fresh());
    }

    public function photo(Request $request): JsonResponse
    {
        $request->validate(['photo' => Photos::REGLE]);

        $boutique = $this->boutique($request);
        $boutique->remplacerPhoto(Photos::stocker($request->file('photo'), "boutiques/{$boutique->id}"));

        return response()->json($boutique->fresh());
    }

    public function supprimerPhoto(Request $request): JsonResponse
    {
        $boutique = $this->boutique($request);
        $boutique->remplacerPhoto(null);

        return response()->json($boutique->fresh());
    }
}
