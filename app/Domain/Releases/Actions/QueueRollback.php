<?php

namespace App\Domain\Releases\Actions;

use App\Domain\Deployments\Enums\DeploymentStatus;
use App\Domain\Deployments\Enums\DeploymentTrigger;
use App\Domain\Deployments\Enums\DeploymentType;
use App\Domain\Deployments\Exceptions\ProjectNotReadyException;
use App\Domain\Deployments\Jobs\DeployJob;
use App\Domain\Deployments\Models\Deployment;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use InvalidArgumentException;

/**
 * REL-2 / REL-4: a rollback is a deployment of type "rollback" that switches
 * `current` to an existing release. It goes through the same queue and
 * project lock as deployments, so it never overlaps one.
 */
final class QueueRollback
{
    public function handle(Project $project, string $release, ?User $user): Deployment
    {
        if (preg_match('/^[0-9]{14}$/', $release) !== 1) {
            throw new InvalidArgumentException('Invalid release name.');
        }

        if ($project->initialized_at === null) {
            throw new ProjectNotReadyException('Initialize the project before rolling back.');
        }

        // Show which commit the release contains.
        $source = $project->deployments()
            ->where('type', DeploymentType::Deploy)
            ->where('release_name', $release)
            ->latest('id')
            ->first();

        $rollback = new Deployment;
        $rollback->project()->associate($project);
        $rollback->user()->associate($user);
        $rollback->type = DeploymentType::Rollback;
        $rollback->trigger = DeploymentTrigger::Manual;
        $rollback->status = DeploymentStatus::Queued;
        $rollback->release_name = $release;
        $rollback->commit_hash = $source?->commit_hash;
        $rollback->commit_message = $source?->commit_message;
        $rollback->commit_author = $source?->commit_author;
        $rollback->save();

        DeployJob::dispatch($rollback);

        return $rollback;
    }
}
