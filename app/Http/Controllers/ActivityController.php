<?php

namespace App\Http\Controllers;

use App\Domain\Activity\ActivityDescription;
use App\Domain\Activity\Models\Activity;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * ACT-1 / ACT-2: who did what and when, filterable by project and user.
 */
class ActivityController extends Controller
{
    public function __invoke(Request $request): Response
    {
        Gate::authorize('viewAny', Project::class);

        $projectId = $request->integer('project') ?: null;
        $userId = $request->integer('user') ?: null;

        $activities = Activity::query()
            ->with(['user:id,name', 'project:id,name'])
            ->when($projectId, fn ($query) => $query->where('project_id', $projectId))
            ->when($userId, fn ($query) => $query->where('user_id', $userId))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return Inertia::render('Activity', [
            'activities' => [
                'data' => $activities->getCollection()->map(fn (Activity $activity): array => [
                    'id' => $activity->id,
                    'action' => $activity->action,
                    'description' => ActivityDescription::for($activity),
                    'user' => $activity->user?->name,
                    'project' => $activity->project === null ? null : ['id' => $activity->project->id, 'name' => $activity->project->name],
                    'created_at' => $activity->created_at?->toIso8601String(),
                ])->all(),
                'next_page_url' => $activities->nextPageUrl(),
                'prev_page_url' => $activities->previousPageUrl(),
            ],
            'filters' => ['project' => $projectId, 'user' => $userId],
            'projects' => Project::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Project $project): array => ['id' => $project->id, 'name' => $project->name])->all(),
            'users' => User::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])->all(),
        ]);
    }
}
