<?php

namespace App\Domain\Deployments\Pipeline\Steps;

use App\Domain\Deployments\Pipeline\DeploymentContext;
use App\Domain\Deployments\Pipeline\FailurePolicy;

/**
 * Rollback step 1 (REL-2): the release to switch to must still exist on the
 * server and look complete.
 */
final class VerifyRelease extends Step
{
    public function name(): string
    {
        return 'verify';
    }

    public function label(): string
    {
        return 'Check the release still exists';
    }

    /**
     * Nothing was created, so there is nothing to remove: just stop.
     */
    public function onFailure(): FailurePolicy
    {
        return FailurePolicy::AbortAndRemoveRelease;
    }

    public function run(DeploymentContext $context): void
    {
        $context->run(
            'test -d '.$context->quotedReleasePath().' && test -d '.$context->quoted('releases/'.$context->releaseName.'/public'),
            "Release {$context->releaseName} is no longer on the server (it may have been cleaned up)",
        );
    }
}
