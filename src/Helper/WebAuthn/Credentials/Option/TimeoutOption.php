<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Helper\WebAuthn\Credentials\Option;

use Dotclear\Helper\WebAuthn\Type\CredentialMethodEnum;
use Dotclear\Interface\Helper\WebAuthn\Credentials\Option\TimeoutOptionInterface;
use stdClass;

/**
 * @brief   WebAuthn public key timeout descriptor.
 *
 * @author  Jean-Christian Paul Denis
 * @since   2.36
 */
class TimeoutOption implements TimeoutOptionInterface
{
    /**
     * Default timeout in seconds.
     *
     * Leaves enough time to user to enter its PIN or to use another device (QR code).
     * WebAuthn specification recommends 300 seconds when user verification is required.
     *
     * @since   2.41
     */
    public const DEFAULT_TIMEOUT = 180;

    /**
     * Maximum timeout in seconds.
     *
     * Must not be greater than challenge time to live (Store::CHALLENGE_TTL).
     *
     * @since   2.41
     */
    public const MAX_TIMEOUT = 300;

    /**
     * The query timeout.
     */
    protected int $timeout;

    /**
     * Configure timeout.
     *
     * @param   array<string, mixed>    $config     The configuration: ['timeout' => int] in seconds
     */
    public function configure(array $config = []): self
    {
        $timeout = isset($config['timeout']) && is_int($config['timeout']) ? $config['timeout'] : self::DEFAULT_TIMEOUT;

        $this->timeout = $timeout < 1 ? self::DEFAULT_TIMEOUT : min($timeout, self::MAX_TIMEOUT);

        return $this;
    }

    public function isConfigured(): bool
    {
        return isset($this->timeout);
    }

    public function parseCredentialTypeOptions(CredentialMethodEnum $method, stdClass $arguments): void
    {
        if ($method    === CredentialMethodEnum::CREATE
            || $method === CredentialMethodEnum::GET
        ) {
            $arguments->timeout = $this->timeout * 1000; // milliseconds
        }
    }
}
