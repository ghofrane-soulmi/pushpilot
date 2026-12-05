<?php

namespace App\Http\Controllers;

use App\Domain\Deployments\Enums\DeploymentStatus;
use App\Domain\Deployments\Models\Deployment;
use App\Domain\Projects\Models\Project;
use App\Domain\Servers\Models\Server;
use App\Http\Resources\DeploymentResource;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * DSH-1 (projects), DSH-2 (recent deployments, live) and DSH-3 (servers).
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $projects = Project::query()->with('server:id,name')->orderBy('name')->get();
        $projectIds = $projects->pluck('id');

        // Latest deployment of each project, and the release that last went live successfully.
        $latest = Deployment::query()
            ->whereIn('id', Deployment::query()->selectRaw('max(id)')->whereIn('project_id', $projectIds)->groupBy('project_id'))
            ->get()
            ->keyBy('project_id');

        $live = Deployment::query()
            ->whereIn('id', Deployment::query()->selectRaw('max(id)')
                ->whereIn('project_id', $projectIds)
                ->where('status', DeploymentStatus::Succeeded)
                ->groupBy('project_id'))
            ->get()
            ->keyBy('project_id');

        $recent = Deployment::query()->with(['project:id,name', 'user:id,name'])->latest('id')->limit(10)->get();

        return Inertia::render('Dashboard', [
            'projects' => $projects->map(function (Project $project) use ($latest, $live): array {
                /** @var Deployment|null $last */
                $last = $latest->get($project->id);
                /** @var Deployment|null $current */
                $current = $live->get($project->id);

                return [
                    'id' => $project->id,
                    'name' => $project->name,
                    'branch' => $project->branch,
                    'server' => $project->server->name,
                    'initialized' => $project->initialized_at !== null,
                    'live_release' => $current?->release_name,
                    'live_commit' => $current?->commit_hash !== null ? substr($current->commit_hash, 0, 7) : null,
                    'last_deployment' => $last === null ? null : [
                        'id' => $last->id,
                        'status' => $last->status->value,
                        'created_at' => $last->created_at?->toIso8601String(),
                    ],
                ];
            })->all(),
            'recentDeployments' => $recent->map(fn (Deployment $deployment): array => [
                ...(new DeploymentResource($deployment))->toArray($request),
                'project' => ['id' => $deployment->project->id, 'name' => $deployment->project->name],
            ])->all(),
            'servers' => Server::query()->orderBy('name')->get()->map(fn (Server $server): array => [
                'id' => $server->id,
                'name' => $server->name,
                'status' => $server->status->value,
                'last_checked_at' => $server->last_checked_at?->toIso8601String(),
            ])->all(),
        ]);
    }
}
