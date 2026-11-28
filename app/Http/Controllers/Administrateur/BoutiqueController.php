<?php

namespace App\Http\Controllers\Administrateur;

use App\Exceptions\ErreurMetier;
use App\Http\Controllers\Controller;
use App\Models\Boutique;
use App\Models\Boutiquier;
use App\Models\JournalAudit;
use App\Models\Vente;
use App\Support\Photos;
use App\Support\Telephone;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BoutiqueController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Boutique::query()
            ->withCount('boutiquiers')
            ->with('abonnementCourant.plan')
            ->orderBy('nom');

        if ($statut = $request->query('statut')) {
            $q->where('statut', $statut);
        }

        if ($terme = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('nom', 'ilike', "%{$terme}%")->orWhere('gerant', 'ilike', "%{$terme}%"));
        }

        return response()->json($q->paginate(20));
    }

    /** Crée la boutique (en attente) et son premier compte boutiquier avec un mot de passe temporaire. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nom' => 'required|string|max:150',
            'gerant' => 'required|string|max:150',
            'telephone' => 'nullable|string|max:30',
            'adresse' => 'nullable|string|max:255',
            'delai_retour_jours' => 'nullable|integer|min:0|max:3650',
            'fuseau_horaire' => ['nullable', Rule::in(DateTimeZone::listIdentifiers())],
            'boutiquier.nom' => 'required|string|max:150',
            'boutiquier.telephone' => ['required', 'string', 'max:30', Rule::unique('boutiquiers', 'telephone')->whereNull('deleted_at')],
            'boutiquier.email' => ['nullable', 'email', Rule::unique('boutiquiers', 'email')->whereNull('deleted_at')],
        ]);

        $admin = $request->user('administrateur');
        $motDePasse = Str::password(10, symbols: false);

        [$boutique, $boutiquier] = DB::transaction(function () use ($data, $admin, $motDePasse) {
            $boutique = Boutique::create([
                'nom' => $data['nom'],
                'slug' => $this->slugUnique($data['nom']),
                'gerant' => $data['gerant'],
                'telephone' => Telephone::normaliser($data['telephone'] ?? null),
                'adresse' => $data['adresse'] ?? null,
                'fuseau_horaire' => $data['fuseau_horaire'] ?? 'Africa/Dakar',
                'delai_retour_jours' => $data['delai_retour_jours'] ?? null,
                'statut' => Boutique::STATUT_EN_ATTENTE,
                'cree_par' => $admin->id,
            ]);

            $boutiquier = Boutiquier::create([
                'boutique_id' => $boutique->id,
                'nom' => $data['boutiquier']['nom'],
                'telephone' => Telephone::normaliser($data['boutiquier']['telephone']),
                'email' => isset($data['boutiquier']['email']) ? mb_strtolower($data['boutiquier']['email']) : null,
                'mot_de_passe' => $motDePasse,
                'statut' => Boutiquier::STATUT_ACTIF,
                'doit_changer_mot_de_passe' => true,
            ]);

            JournalAudit::enregistrer($admin, 'boutique.creee', $boutique, null, $boutique->only(['nom', 'gerant']), $boutique->id);

            return [$boutique, $boutiquier];
        });

        return response()->json([
            'boutique' => $boutique,
            'boutiquier' => $boutiquier,
            // Affiché une seule fois : l'administrateur le transmet au boutiquier.
            'mot_de_passe_temporaire' => $motDePasse,
        ], 201);
    }

    public function show(Boutique $boutique): JsonResponse
    {
        $boutique->load(['boutiquiers', 'abonnementCourant.plan', 'createur:id,nom'])
            ->loadCount(['boutiquiers', 'produits', 'ventes']);

        return response()->json($boutique);
    }

    public function update(Request $request, Boutique $boutique): JsonResponse
    {
        $data = $request->validate([
            'nom' => 'sometimes|string|max:150',
            'gerant' => 'sometimes|string|max:150',
            'telephone' => 'nullable|string|max:30',
            'adresse' => 'nullable|string|max:255',
            'delai_retour_jours' => 'nullable|integer|min:0|max:3650',
            'fuseau_horaire' => ['sometimes', Rule::in(DateTimeZone::listIdentifiers())],
        ]);

        if (array_key_exists('telephone', $data)) {
            $data['telephone'] = Telephone::normaliser($data['telephone']);
        }

        $avant = $boutique->only(array_keys($data));
        $boutique->update($data);

        JournalAudit::enregistrer($request->user('administrateur'), 'boutique.modifiee', $boutique, $avant, $data, $boutique->id);

        return response()->json($boutique->fresh());
    }

    /** Une boutique qui a déjà vendu ne se supprime pas : on la suspend. */
    public function destroy(Request $request, Boutique $boutique): JsonResponse
    {
        if (Vente::where('boutique_id', $boutique->id)->exists()) {
            throw new ErreurMetier('BOUTIQUE_NON_SUPPRIMABLE', 'Cette boutique a des ventes enregistrées : suspendez-la plutôt.');
        }

        DB::transaction(function () use ($request, $boutique) {
            $boutique->suspendre('Boutique supprimée');
            $boutique->boutiquiers()->delete();
            $boutique->delete();

            JournalAudit::enregistrer($request->user('administrateur'), 'boutique.supprimee', $boutique, null, null, $boutique->id);
        });

        return response()->json(['message' => 'Boutique supprimée.']);
    }

    public function suspendre(Request $request, Boutique $boutique): JsonResponse
    {
        $data = $request->validate(['motif' => 'required|string|max:500']);

        $avant = ['statut' => $boutique->statut];
        $boutique->suspendre($data['motif']);

        JournalAudit::enregistrer($request->user('administrateur'), 'boutique.suspendue', $boutique, $avant, ['statut' => 'suspendue', 'motif' => $data['motif']], $boutique->id);

        return response()->json($boutique->fresh());
    }

    public function activer(Request $request, Boutique $boutique): JsonResponse
    {
        $avant = ['statut' => $boutique->statut];
        $boutique->activer();

        JournalAudit::enregistrer($request->user('administrateur'), 'boutique.activee', $boutique, $avant, ['statut' => 'active'], $boutique->id);

        return response()->json($boutique->fresh());
    }

    public function photo(Request $request, Boutique $boutique): JsonResponse
    {
        $request->validate(['photo' => Photos::REGLE]);

        $boutique->remplacerPhoto(Photos::stocker($request->file('photo'), "boutiques/{$boutique->id}"));

        return response()->json($boutique->fresh());
    }

    private function slugUnique(string $nom): string
    {
        $base = Str::slug($nom) ?: 'boutique';

        do {
            $slug = $base . '-' . Str::lower(Str::random(4));
        } while (Boutique::withTrashed()->where('slug', $slug)->exists());

        return $slug;
    }
}
