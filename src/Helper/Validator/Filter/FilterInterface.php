<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Filter;

/**
 * Interface de base pour les filtres
 */
interface FilterInterface
{
    /**
     * Applique le filtre à une valeur
     *
     * @param mixed $value Valeur à filtrer
     *
     * @return mixed Valeur filtrée
     */
    public function apply(mixed $value): mixed;
}
