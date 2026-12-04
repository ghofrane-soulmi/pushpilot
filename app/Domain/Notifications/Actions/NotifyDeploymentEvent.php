<?php

namespace App\Domain\Notifications\Actions;

use App\Domain\Deployments\Models\Deployment;
use App\Domain\Notifications\DeploymentMessage;
use App\Domain\Notifications\Enums\NotificationEvent;
use App\Domain\Notifications\Jobs\SendDeploymentNotification;
use App\Domain\Notifications\Models\NotificationChannel;

/**
 * NOT-2: queue one notification per channel that subscribed to the event.
 * Never throws: a notification problem must not affect a deployment.
 */
final class NotifyDeploymentEvent
{
    public function handle(Deployment $deployment, NotificationEvent $event): int
    {
        try {
            $channels = NotificationChannel::query()
                ->where('project_id', $deployment->project_id)
                ->where('enabled', true)
                ->get()
                ->filter(fn (NotificationChannel $channel): bool => $channel->wants($event));

            if ($channels->isEmpty()) {
                return 0;
            }

            $message = DeploymentMessage::for($deployment->loadMissing(['project', 'user']), $event)->toArray();

            foreach ($channels as $channel) {
                SendDeploymentNotification::dispatch($channel->id, $message);
            }

            return $channels->count();
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }
}
