<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Exception;

use LogicException;

/**
 * Exception levée lorsque le schéma de validation est invalide (erreur de programmation).
 *
 * Contrairement à ValidationException, elle ne concerne pas les données validées :
 * règle inconnue, valeur de règle mal typée, type de validateur inconnu…
 * Elle n'est donc jamais transformée en erreur de champ.
 */
final class SchemaException extends LogicException
{
}
