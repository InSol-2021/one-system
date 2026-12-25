<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An SSO request that was refused for a reason the caller may know.
 *
 * The message goes to the client; the reason is the audit log action.
 */
final class SsoException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly string $reason,
    ) {
        parent::__construct($message, $status);
    }
}
