<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class Photos
{
    public const REGLE = 'required|image|mimes:jpg,jpeg,png,webp|max:2048';

    /** Enregistre sur le disque "public" et renvoie le chemin relatif (à stocker en base). */
    public static function stocker(UploadedFile $fichier, string $dossier): string
    {
        return $fichier->storeAs($dossier, Str::uuid() . '.' . $fichier->extension(), 'public');
    }
}
