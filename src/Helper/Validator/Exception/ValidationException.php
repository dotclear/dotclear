<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Exception;

use Exception;

/**
 * Exception levée lorsque la validation échoue
 */
final class ValidationException extends Exception
{
    /**
     * @param array<string, string>     $errors     Tableau des erreurs (clé => message)
     * @param int                       $code       Code de l'exception
     * @param Exception                 $previous   Exception précédente
     */
    public function __construct(private array $errors, int $code = 0, ?Exception $previous = null)
    {
        parent::__construct(
            'Validation failed: ' . implode(', ', $this->errors),
            $code,
            $previous
        );
    }

    /**
     * Récupère toutes les erreurs
     *
     * @return array<string, string> Tableau des erreurs (clé => message)
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Récupère la première erreur
     */
    public function getFirstError(): string
    {
        $firstKey = array_key_first($this->errors);

        return $firstKey !== null ? $this->errors[$firstKey] : '';
    }

    /**
     * Récupère les erreurs pour un champ spécifique
     */
    public function getError(string $field): string
    {
        return $this->errors[$field] ?? '';
    }

    /**
     * Vérifie si un champ a une erreur
     */
    public function hasError(string $field): bool
    {
        return isset($this->errors[$field]);
    }
}
