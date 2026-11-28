<?php

namespace App\Console\Commands;

use App\Models\Administrateur;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Création d'un administrateur en ligne de commande.
 *
 * Volontairement PAS d'API publique pour cela : une route "créer un administrateur"
 * ouverte permettrait à n'importe qui de prendre le contrôle de la plateforme.
 * Les administrateurs suivants se créent depuis l'application (écran Administrateurs).
 *
 *   php artisan administrateur:creer
 *   php artisan administrateur:creer --nom="Moussa" --email=admin@exemple.com
 */
class CreerAdministrateur extends Command
{
    protected $signature = 'administrateur:creer
                            {--nom= : Nom complet}
                            {--email= : Adresse e-mail (identifiant de connexion)}
                            {--mot-de-passe= : Mot de passe (8 caractères minimum) — sinon demandé en saisie masquée}';

    protected $description = 'Crée un compte administrateur de la plateforme';

    public function handle(): int
    {
        $nom = $this->option('nom') ?: $this->ask('Nom complet');
        $email = mb_strtolower(trim((string) ($this->option('email') ?: $this->ask('E-mail'))));
        $motDePasse = $this->option('mot-de-passe') ?: $this->secret('Mot de passe (8 caractères minimum)');

        $validateur = Validator::make(
            ['nom' => $nom, 'email' => $email, 'mot_de_passe' => $motDePasse],
            [
                'nom' => 'required|string|max:150',
                'email' => ['required', 'email', Rule::unique('administrateurs', 'email')->whereNull('deleted_at')],
                'mot_de_passe' => ['required', 'string', Password::min(8)],
            ]
        );

        if ($validateur->fails()) {
            foreach ($validateur->errors()->all() as $erreur) {
                $this->error($erreur);
            }

            return self::FAILURE;
        }

        Administrateur::create([
            'nom' => $nom,
            'email' => $email,
            'mot_de_passe' => $motDePasse, // haché automatiquement par le cast "hashed"
        ]);

        $this->info("Administrateur « {$nom} » créé. Connexion : {$email}");

        return self::SUCCESS;
    }
}
