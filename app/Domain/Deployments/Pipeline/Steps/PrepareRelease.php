<?php

namespace App\Domain\Deployments\Pipeline\Steps;

use App\Domain\Deployments\Pipeline\DeploymentContext;

/**
 * Step 1: make sure releases/ and shared/ exist and the new release name is
 * free, and remember which release is live now (for automatic rollback).
 */
final class PrepareRelease extends Step
{
    public function name(): string
    {
        return 'prepare';
    }

    public function label(): string
    {
        return 'Prepare release';
    }

    public function run(DeploymentContext $context): void
    {
        $context->run(
            'mkdir -p '.$context->quoted('releases').' '.$context->quoted('shared')
            .' && test ! -e '.$context->quotedReleasePath(),
            'Could not prepare the release directory',
        );

        $current = $context->capture('readlink '.$context->quoted('current'));
        $previous = basename(trim($current->output));

        if ($current->successful() && preg_match('/^[0-9]{14}$/', $previous) === 1) {
            $context->deployment->previous_release = $previous;
            $context->deployment->save();
            $context->logger->info("Live release before this deployment: {$previous}");
        }
    }
}
