<?php

namespace App\Domain\Deployments\Exceptions;

use RuntimeException;

/**
 * The new release is live but failed its health check (PRJ-8).
 */
final class HealthCheckFailedException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $rolledBack)
    {
        parent::__construct($message);
    }
}
