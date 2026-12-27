<?php

/**
 * @package Dotclear
 *
 * @copyright Olivier Meunier & Association Dotclear
 * @copyright AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Helper\Network\XmlRpc;

use Exception;

/**
 * @class Value
 *
 * XLM-RPC helpers
 */
class Value
{
    /**
     * Constructor
     *
     * @param mixed           $data        Data value
     * @param string|false    $type        Data type
     */
    public function __construct(
        protected mixed $data,
        protected string|false $type = false
    ) {
        if ($this->type === false) {
            $this->type = $this->calculateType();
        }

        if (($this->type === 'struct' || $this->type === 'array') && is_array($this->data)) {
            // Turn all the values in the array in to new Value objects
            foreach ($this->data as $key => $value) {
                $this->data[$key] = new Value($value);
            }
        }
    }

    /**
     * XML Data
     *
     * Returns an XML subset of the Value.
     */
    public function getXml(): string
    {
        // Return XML for this value
        switch ($this->type) {
            case 'boolean':
            case 'bool':
                $value = is_null($this->data) ? '' : ((bool) $this->data ? '1' : '0');

                return '<boolean>' . $value . '</boolean>';

            case 'integer':
            case 'int':
                $value = is_bool($this->data) || is_numeric($this->data) ? (int) $this->data : '';
                if ($value === '') {
                    if (is_string($this->data)) {
                        $value = 0;
                    } elseif (is_array($this->data)) {
                        $value = $this->data === [] ? 0 : 1;
                    }
                }

                return '<int>' . $value . '</int>';

            case 'double':
            case 'float':
                $value = is_bool($this->data) || is_numeric($this->data) ? (float) $this->data : '';
                if ($value === '') {
                    if (is_string($this->data)) {
                        $value = 0;
                    } elseif (is_array($this->data)) {
                        $value = $this->data === [] ? 0 : 1;
                    }
                }

                return '<double>' . $value . '</double>';

            case 'string':
                $value = is_scalar($value = $this->data) ? htmlspecialchars((string) $value) : '';

                return '<string>' . $value . '</string>';

            case 'array':
                $return = '<array><data>' . "\n";
                foreach ((array) $this->data as $item) {
                    $value = $item instanceof Value ? $item->getXml() : (new self($item))->getXml();
                    $return .= '  <value>' . $value . "</value>\n";
                }

                return $return . '</data></array>';

            case 'struct':
                $return = '<struct>' . "\n";
                foreach ((array) $this->data as $name => $value) {
                    $member_value = $value instanceof Value ? $value->getXml() : (new self($value))->getXml();
                    $member_name  = sprintf('%s', $name);
                    $return .= '  <member><name>' . $member_name . '</name><value>' . $member_value . '</value></member>' . "\n";
                }

                return $return . '</struct>';

            case 'date':
                return $this->data instanceof Date ?
                    $this->data->getXml() :
                    (new Date(is_bool($this->data) || is_numeric($this->data) ? (int) $this->data : 0))->getXml();

            case 'base64':
                return $this->data instanceof Base64 ?
                    $this->data->getXml() :
                    (new Base64(is_scalar($this->data) ? (string) $this->data : ''))->getXml();
        }

        return '';
    }

    /**
     * Calculate Type
     *
     * Returns the type of the value if it was not given in constructor.
     */
    protected function calculateType(): string
    {
        if ($this->data === true || $this->data === false) {
            return 'boolean';
        }

        if (is_int($this->data)) {
            return 'int';
        }

        if (is_float($this->data)) {
            return 'double';
        }

        # Deal with xmlrpc object types base64 and date
        if ($this->data instanceof Date) {
            return 'date';
        }

        if ($this->data instanceof Base64) {
            return 'base64';
        }

        # If it is a normal PHP object convert it in to a struct
        if (is_object($this->data)) {
            try {
                $this->data = @get_object_vars($this->data);
            } catch (Exception) {
            }

            return 'struct';
        }

        if (!is_array($this->data)) {
            return 'string';
        }

        # We have an array - is it an array or a struct ?
        if ($this->isStruct($this->data)) {
            return 'struct';
        }

        return 'array';
    }

    /**
     * Data is struct (associative array)
     *
     * Returns true if <var>$array</var> is a Struct and not only an Array.
     *
     * @param array<mixed>|array<string, mixed>        $array        Array
     */
    protected function isStruct(array $array): bool
    {
        return array_filter(array_keys($array), is_string(...)) !== [];
    }
}
