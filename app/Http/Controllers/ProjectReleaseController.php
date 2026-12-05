<?php

namespace App\Http\Controllers;

use App\Domain\Deployments\Exceptions\ProjectNotReadyException;
use App\Domain\Projects\Models\Project;
use App\Domain\Releases\Actions\ListReleases;
use App\Domain\Releases\Actions\QueueRollback;
use App\Http\Resources\ProjectResource;
use App\Models\User;
use App\Support\Ssh\Exceptions\SshException;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * REL-1 (list releases) and REL-2 (one-click rollback).
 */
class ProjectReleaseController extends Controller
{
    public function index(Request $request, Project $project, ListReleases $listReleases): Response
    {
        Gate::authorize('view', $project);

        $project->load(['server', 'hooks']);
        $releases = [];
        $error = null;

        if ($project->initialized_at === null) {
            $error = 'Initialize the project and deploy it to see its releases.';
        } else {
            try {
                $releases = $listReleases->handle($project);
            } catch (SshException $e) {
                $error = 'Could not read the releases from the server: '.$e->getMessage();
            }
        }

        return Inertia::render('projects/Releases', [
            'project' => (new ProjectResource($project))->withSettings($request),
            'releases' => $releases,
            'error' => $error,
        ]);
    }

    public function rollback(Project $project, string $release, QueueRollback $queueRollback, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('deploy', $project);

        try {
            $rollback = $queueRollback->handle($project, $release, $user);
            $this->logActivity('rollback.started', $rollback, ['project' => $project->name, 'release' => $release]);
        } catch (ProjectNotReadyException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return to_route('projects.releases.index', $project);
        }

        return to_route('deployments.show', $rollback);
    }
}
