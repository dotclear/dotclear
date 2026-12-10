<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Filter;

use Dotclear\Helper\Html\Html;
use Dotclear\Helper\Validator\Exception\SchemaException;

/**
 * Gestionnaire de filtres pour la validation
 *
 * Les filtres se rangent en trois familles :
 *
 * - filtres de normalisation (trim, strtolower, strtoupper, mb_strtolower) : ils nettoient
 *   la valeur saisie sans dépendre de l'endroit où elle sera utilisée, on peut les appliquer
 *   en entrée sans risque ;
 * - filtres de retrait du balisage (strip_tags, html_clean) : ils suppriment du texte (tout ce
 *   qui ressemble à une balise, par exemple « a <b » devient « a ») et ne sont pas un
 *   échappement : la valeur doit quand même être échappée à l'affichage ;
 * - filtres de sortie (htmlspecialchars, urlencode, rawurlencode) :
 *   ils préparent la valeur pour un contexte précis (HTML, URL). Appliqués en entrée, la valeur
 *   stockée est déjà transformée : elle sera encodée deux fois si on l'échappe à nouveau à
 *   l'affichage, et mal encodée si elle sert dans un autre contexte (texte brut, JSON, SQL…).
 *   À réserver aux valeurs utilisées tout de suite dans ce seul contexte ; sinon, valider en
 *   entrée et échapper à la sortie (Html::escapeHTML(), Html::escapeURL(), etc.).
 *
 * Il n'y a volontairement pas de filtre addslashes : il ne protège d'aucune injection
 * (SQL, HTML ou JavaScript). Pour la base de données, utiliser les requêtes préparées ou
 * l'échappement du gestionnaire de base de données.
 */
final class FilterManager
{
    /**
     * Built-in filters, which can be neither replaced nor removed.
     *
     * @var list<string>
     */
    public const BUILTIN_FILTERS = [
        'trim',
        'strip_tags',
        'htmlspecialchars',
        'html_clean',
        'strtolower',
        'strtoupper',
        'mb_strtolower',
        'rawurlencode',
        'urlencode',
    ];

    /**
     * Liste des filtres
     *
     * @var array<string, FilterInterface|callable>
     */
    private static array $filters = [];

    /**
     * Initialise les filtres par défaut
     */
    private static function initializeFilters(): void
    {
        if (self::$filters !== []) {
            return;
        }

        self::$filters = [
            'trim' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? trim($value) : $value;
                }
            },
            'strip_tags' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? strip_tags($value) : $value;
                }
            },
            'htmlspecialchars' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? htmlspecialchars($value, ENT_QUOTES, 'UTF-8') : $value;
                }
            },
            'html_clean' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? Html::clean($value) : $value;
                }
            },
            'strtolower' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? strtolower($value) : $value;
                }
            },
            'strtoupper' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? strtoupper($value) : $value;
                }
            },
            'mb_strtolower' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? mb_strtolower($value) : $value;
                }
            },
            'rawurlencode' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? rawurlencode($value) : $value;
                }
            },
            'urlencode' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? urlencode($value) : $value;
                }
            },
        ];
    }

    /**
     * Applique un ou plusieurs filtres à une valeur
     *
     * @param mixed                         $value      Valeur à filtrer
     * @param string|array<string|callable> $filters    Filtre(s) à appliquer
     *
     * @return mixed Valeur filtrée
     */
    public static function apply(mixed $value, string|array $filters): mixed
    {
        self::initializeFilters();

        if (is_string($filters)) {
            $filters = [$filters];
        }

        foreach ($filters as $filter) {
            if (is_string($filter)) {
                if (isset(self::$filters[$filter])) {
                    $filterInstance = self::$filters[$filter];
                    if ($filterInstance instanceof FilterInterface) {
                        $value = $filterInstance->apply($value);
                    } else {
                        // $filterInstance is callable here
                        /** @var callable $filterInstance */
                        $value = $filterInstance($value);
                    }
                } else {
                    throw new SchemaException(sprintf('Unknown filter "%s"', $filter));
                }
            } else {
                // $filter is callable here
                /** @var callable $filter */
                $value = $filter($value);
            }
        }

        return $value;
    }

    /**
     * Ajoute un filtre personnalisé
     *
     * @param string                    $name   Nom du filtre
     * @param FilterInterface|callable  $filter Instance de FilterInterface ou callable
     */
    public static function addFilter(string $name, FilterInterface|callable $filter): void
    {
        self::initializeFilters();

        // Un filtre existant n'est jamais remplacé : un plugin ne doit pas pouvoir changer
        // en silence le comportement d'un filtre utilisé par le cœur ou par un autre plugin.
        if (isset(self::$filters[$name])) {
            throw new SchemaException(sprintf('Filter "%s" already exists and cannot be replaced', $name));
        }

        self::$filters[$name] = $filter;
    }

    /**
     * Supprime un filtre
     */
    public static function removeFilter(string $name): void
    {
        self::initializeFilters();

        // Les filtres natifs ne peuvent pas être retirés (sinon on pourrait les remplacer)
        if (in_array($name, self::BUILTIN_FILTERS, true)) {
            throw new SchemaException(sprintf('Built-in filter "%s" cannot be removed', $name));
        }

        unset(self::$filters[$name]);
    }

    /**
     * Vérifie si un filtre existe
     */
    public static function hasFilter(string $name): bool
    {
        self::initializeFilters();

        return isset(self::$filters[$name]);
    }

    /**
     * Récupère la liste des filtres disponibles
     *
     * @return array<int, string>
     */
    public static function getFilters(): array
    {
        self::initializeFilters();

        return array_keys(self::$filters);
    }
}
