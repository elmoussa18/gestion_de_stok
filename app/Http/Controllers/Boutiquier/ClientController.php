<?php

namespace App\Http\Controllers\Boutiquier;

use App\Exceptions\ErreurMetier;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Vente;
use App\Support\Telephone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Client::query()->orderBy('nom');

        if ($terme = trim((string) $request->query('q'))) {
            $q->where('nom', 'ilike', "%{$terme}%");
        }

        $page = $q->paginate(min((int) $request->query('par_page', 50), 200));

        // Dettes des clients de la page en une seule requête
        $dettes = Vente::query()
            ->empruntsOuverts()
            ->whereIn('client_id', $page->getCollection()->pluck('id'))
            ->selectRaw('client_id, SUM(total - total_retourne - montant_verse) as dette, COUNT(*) as nb')
            ->groupBy('client_id')
            ->get()
            ->keyBy('client_id');

        $page->getCollection()->transform(function (Client $c) use ($dettes) {
            $c->setAttribute('dette', round((float) ($dettes[$c->id]->dette ?? 0), 2));
            $c->setAttribute('nb_emprunts', (int) ($dettes[$c->id]->nb ?? 0));

            return $c;
        });

        return response()->json($page);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => 'sometimes|uuid',
            'nom' => 'required|string|max:150',
            'telephone' => 'nullable|string|max:30',
        ]);

        $data['nom'] = trim($data['nom']);
        $data['telephone'] = Telephone::normaliser($data['telephone'] ?? null);

        return response()->json(Client::create($data), 201);
    }

    public function show(Client $client): JsonResponse
    {
        $emprunts = Vente::query()
            ->empruntsOuverts()
            ->where('client_id', $client->id)
            ->with('lignes:id,vente_id,produit_nom,unite_nom,quantite')
            ->orderBy('vendu_at')
            ->get();

        $client->setAttribute('dette', round((float) $emprunts->sum('dette'), 2));
        $client->setAttribute('emprunts', $emprunts);

        return response()->json($client);
    }

    public function update(Request $request, Client $client): JsonResponse
    {
        $data = $request->validate([
            'nom' => 'sometimes|string|max:150',
            'telephone' => 'nullable|string|max:30',
        ]);

        if (isset($data['nom'])) {
            $data['nom'] = trim($data['nom']);
        }
        if (array_key_exists('telephone', $data)) {
            $data['telephone'] = Telephone::normaliser($data['telephone']);
        }

        $client->update($data);

        return response()->json($client->fresh());
    }

    public function destroy(Client $client): JsonResponse
    {
        if ($client->dette() > 0) {
            throw new ErreurMetier('CLIENT_AVEC_DETTE', 'Ce client a encore des emprunts à régler.');
        }

        $client->delete();

        return response()->json(['message' => 'Client supprimé.']);
    }
}
