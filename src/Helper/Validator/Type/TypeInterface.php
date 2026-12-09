<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

/**
 * Interface de base pour les validateurs de type
 */
interface TypeInterface
{
    /**
     * Valide et convertit une valeur
     *
     * @param mixed                     $value      Valeur à valider
     * @param mixed                     $default    Valeur par défaut si non définie
     * @param array<string, mixed>      $rules      Règles de validation (ex: ['min' => 0, 'max' => 100])
     * @param array<string|callable>    $filters    Filtres à appliquer (ex: ['trim', 'strip_tags'])
     *
     * @return mixed Valeur validée et filtrée
     *
     * @throws \InvalidArgumentException Si la validation échoue
     */
    public function validate(
        mixed $value,
        mixed $default = null,
        array $rules = [],
        array $filters = []
    ): mixed;
}
