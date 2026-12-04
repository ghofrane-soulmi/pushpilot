<?php

namespace App\Domain\Deployments\Pipeline\Steps;

use App\Domain\Deployments\Exceptions\HealthCheckFailedException;
use App\Domain\Deployments\Exceptions\StepFailedException;
use App\Domain\Deployments\Pipeline\DeploymentContext;
use App\Domain\Deployments\Pipeline\FailurePolicy;
use App\Domain\Projects\Rules\ProjectPatterns;
use App\Support\Ssh\Exceptions\SshException;
use App\Support\Ssh\Shell;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Step 11 (PRJ-8): request the health-check URL from Pushpilot and expect the
 * configured status. On failure, switch `current` back to the previous release
 * when automatic rollback is enabled.
 */
final class RunHealthCheck extends Step
{
    public function name(): string
    {
        return 'health';
    }

    public function label(): string
    {
        return 'Health check';
    }

    public function shouldRun(DeploymentContext $context): bool
    {
        return $context->project->health_check_url !== null;
    }

    public function onFailure(): FailurePolicy
    {
        return FailurePolicy::Warn;
    }

    public function run(DeploymentContext $context): void
    {
        $url = (string) $context->project->health_check_url;
        $expected = $context->project->health_check_status;
        $attempts = max(1, (int) config('pushpilot.health_check.attempts'));
        $delay = max(0, (int) config('pushpilot.health_check.delay'));
        $timeout = max(1, (int) config('pushpilot.health_check.timeout'));
        $last = 'no response';

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $status = $this->status($url, $timeout);
            $last = $status === null ? 'no response' : "HTTP {$status}";
            $context->logger->info("GET {$url} → {$last} (attempt {$attempt}/{$attempts}, expecting {$expected})");

            if ($status === $expected) {
                return;
            }

            if ($attempt < $attempts && $delay > 0) {
                sleep($delay);
            }
        }

        $message = "The health check got {$last} instead of {$expected}.";

        if (! $context->project->auto_rollback) {
            throw new HealthCheckFailedException($message.' The new release is live; automatic rollback is off.', false);
        }

        $previous = $context->deployment->previous_release;

        if ($previous === null) {
            throw new HealthCheckFailedException($message.' There is no previous release to roll back to; the new release stays live.', false);
        }

        $this->rollBackTo($context, $previous);

        throw new HealthCheckFailedException($message." Rolled back to release {$previous}.", true);
    }

    private function status(string $url, int $timeout): ?int
    {
        try {
            return Http::timeout($timeout)->connectTimeout($timeout)->withoutRedirecting()->get($url)->status();
        } catch (ConnectionException) {
            return null;
        }
    }

    private function rollBackTo(DeploymentContext $context, string $release): void
    {
        $context->logger->info("Rolling back to {$release}…");

        try {
            $context->run(
                'cd '.$context->quoted()
                .' && test -d '.Shell::quote('releases/'.$release)
                .' && ln -nfs '.Shell::quote('releases/'.$release).' current.tmp'
                .' && mv -Tf current.tmp current',
                'Could not switch back to the previous release',
            );

            $service = $context->project->php_fpm_service;

            if ($service !== null && ProjectPatterns::isPhpFpmService($service)) {
                $context->run('sudo -n systemctl reload '.Shell::quote($service), "Could not reload {$service}");
            }
        } catch (StepFailedException|SshException $e) {
            throw new HealthCheckFailedException('The health check failed and the automatic rollback could not complete: '.$e->getMessage(), false);
        }
    }
}
