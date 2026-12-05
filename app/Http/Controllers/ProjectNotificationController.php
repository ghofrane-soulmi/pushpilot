<?php

namespace App\Http\Controllers;

use App\Domain\Notifications\DeploymentMessage;
use App\Domain\Notifications\Enums\ChannelType;
use App\Domain\Notifications\Enums\NotificationEvent;
use App\Domain\Notifications\Models\NotificationChannel;
use App\Domain\Notifications\Senders\ChannelSender;
use App\Domain\Notifications\Senders\NotificationFailedException;
use App\Domain\Projects\Models\Project;
use App\Http\Requests\Projects\NotificationChannelRequest;
use App\Http\Resources\ProjectResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * NOT-1 / NOT-4: notification channels of a project. Webhook URLs are
 * write-only: the page only ever shows a masked form.
 */
class ProjectNotificationController extends Controller
{
    public function index(Request $request, Project $project): Response
    {
        Gate::authorize('update', $project);

        $project->load(['server', 'hooks', 'notificationChannels']);

        return Inertia::render('projects/Notifications', [
            'project' => (new ProjectResource($project))->withSettings($request),
            'channels' => $project->notificationChannels->map(fn (NotificationChannel $channel): array => [
                'id' => $channel->id,
                'type' => $channel->type->value,
                'type_label' => $channel->type->label(),
                'target' => $channel->maskedTarget(),
                'events' => $channel->events,
            ])->all(),
            'channelTypes' => array_map(fn (ChannelType $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
                'hint' => $type->targetHint(),
            ], ChannelType::cases()),
            'events' => array_map(fn (NotificationEvent $event): array => [
                'value' => $event->value,
                'label' => $event->label(),
            ], NotificationEvent::cases()),
        ]);
    }

    public function store(NotificationChannelRequest $request, Project $project): RedirectResponse
    {
        Gate::authorize('update', $project);

        $channel = $project->notificationChannels()->create([
            'type' => $request->enum('type', ChannelType::class),
            'target' => $request->string('target')->toString(),
            'events' => array_values($request->validated('events')),
            'enabled' => true,
        ]);
        $this->logActivity('notification_channel.added', $project, ['type' => $channel->type->label()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Notification channel added.')]);

        return to_route('projects.notifications.index', $project);
    }

    public function destroy(Project $project, NotificationChannel $channel): RedirectResponse
    {
        Gate::authorize('update', $project);
        abort_unless($channel->project_id === $project->id, 404);

        $channel->delete();
        $this->logActivity('notification_channel.removed', $project, ['type' => $channel->type->label()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Notification channel removed.')]);

        return to_route('projects.notifications.index', $project);
    }

    /**
     * NOT-4: send right away (not queued) so the result shows on the page.
     */
    public function test(Project $project, NotificationChannel $channel, ChannelSender $sender): RedirectResponse
    {
        Gate::authorize('update', $project);
        abort_unless($channel->project_id === $project->id, 404);

        $latest = $project->deployments()->with(['project', 'user'])->latest('id')->first();
        $message = $latest !== null
            ? DeploymentMessage::for($latest, NotificationEvent::Succeeded)
            : new DeploymentMessage(
                NotificationEvent::Succeeded,
                "Test notification: {$project->name}",
                ['Project' => $project->name, 'Branch' => $project->branch, 'Commit' => 'none yet', 'Author' => 'Pushpilot'],
                route('projects.show', $project),
            );

        try {
            $sender->send($channel, new DeploymentMessage(
                $message->event,
                '[Test] '.$message->title,
                $message->fields,
                $message->url,
            ));
        } catch (NotificationFailedException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Test failed: ').$e->getMessage()]);

            return to_route('projects.notifications.index', $project);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Test notification sent to :channel.', ['channel' => $channel->type->label()])]);

        return to_route('projects.notifications.index', $project);
    }
}
