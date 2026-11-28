<?php

namespace App\Http\Controllers;

use App\Models\Boutique;
use App\Models\Boutiquier;
use Illuminate\Http\Request;

abstract class Controller
{
    /** Boutiquier connecté (guard "boutiquier"). */
    protected function boutiquier(Request $request): Boutiquier
    {
        return $request->user('boutiquier');
    }

    /** Boutique du boutiquier connecté : jamais lue depuis la requête. */
    protected function boutique(Request $request): Boutique
    {
        return $this->boutiquier($request)->boutique;
    }
}
