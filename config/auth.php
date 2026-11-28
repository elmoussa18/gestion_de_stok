<?php

use App\Models\Administrateur;
use App\Models\Boutiquier;
use App\Models\User;

return [

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],

        // Espace administrateur (tokens Sanctum)
        'administrateur' => [
            'driver' => 'sanctum',
            'provider' => 'administrateurs',
        ],

        // Espace boutiquier (tokens Sanctum)
        'boutiquier' => [
            'driver' => 'sanctum',
            'provider' => 'boutiquiers',
        ],
    ],

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],

        'administrateurs' => [
            'driver' => 'eloquent',
            'model' => Administrateur::class,
        ],

        'boutiquiers' => [
            'driver' => 'eloquent',
            'model' => Boutiquier::class,
        ],
    ],

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],

        'administrateurs' => [
            'provider' => 'administrateurs',
            'table' => 'administrateur_reinitialisations',
            'expire' => 30,
            'throttle' => 60,
        ],

        'boutiquiers' => [
            'provider' => 'boutiquiers',
            'table' => 'boutiquier_reinitialisations',
            'expire' => 30,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];