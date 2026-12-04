<?php

namespace App\Domain\Notifications\Jobs;

use App\Domain\Notifications\DeploymentMessage;
use App\Domain\Notifications\Models\NotificationChannel;
use App\Domain\Notifications\Senders\ChannelSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Delivers one notification. Unlike deploy steps, sending is safe to retry
 * (spec 9.3), so a temporary Discord/Slack/SMTP error is retried with backoff.
 */
final class SendDeploymentNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /**
     * @param  array{event: string, title: string, fields: array<string, string>, url: string, error: string|null}  $message
     */
    public function __construct(
        public readonly int $channelId,
        public readonly array $message,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(ChannelSender $sender): void
    {
        $channel = NotificationChannel::query()->find($this->channelId);

        // Deleted or disabled since the event: nothing to send.
        if ($channel === null || ! $channel->enabled) {
            return;
        }

        $sender->send($channel, DeploymentMessage::fromArray($this->message));
    }
}
