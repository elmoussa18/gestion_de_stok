<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Erreur prévue par les règles métier. Toujours rendue en JSON :
 *   { "code": "STOCK_INSUFFISANT", "message": "...", "details": {...} }
 * Flutter se base sur "code" (jamais sur le texte du message).
 */
class ErreurMetier extends RuntimeException
{
    public function __construct(
        public readonly string $codeErreur,
        string $message,
        public readonly int $status = 422,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    /** Erreur d'accès (compte, boutique, abonnement, mot de passe). */
    public static function blocage(string $code): self
    {
        $messages = [
            'COMPTE_SUSPENDU' => 'Votre compte est suspendu. Contactez l’administrateur.',
            'BOUTIQUE_EN_ATTENTE' => 'Votre boutique n’est pas encore activée.',
            'BOUTIQUE_SUSPENDUE' => 'Votre boutique est suspendue. Contactez l’administrateur.',
            'ABONNEMENT_EXPIRE' => 'Votre abonnement a expiré. Contactez l’administrateur pour le renouveler.',
            'CHANGEMENT_MOT_DE_PASSE_REQUIS' => 'Vous devez changer votre mot de passe temporaire.',
            'ADMIN_DESACTIVE' => 'Ce compte administrateur est désactivé.',
        ];

        return new self($code, $messages[$code] ?? 'Accès refusé.', 403);
    }

    public function render($request): JsonResponse
    {
        return response()->json(array_filter([
            'code' => $this->codeErreur,
            'message' => $this->getMessage(),
            'details' => $this->details ?: null,
        ], fn ($v) => $v !== null), $this->status);
    }

    /** Erreur attendue : inutile de la tracer dans les logs. */
    public function report(): bool
    {
        return false;
    }
}
