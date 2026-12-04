<?php

namespace App\Domain\Notifications;

use App\Domain\Deployments\Enums\DeploymentType;
use App\Domain\Deployments\Models\Deployment;
use App\Domain\Notifications\Enums\NotificationEvent;

/**
 * NOT-3: what every notification says, whatever the channel. Built from
 * public deployment fields only: never secrets or log output.
 */
final readonly class DeploymentMessage
{
    /**
     * @param  array<string, string>  $fields  label => value
     */
    public function __construct(
        public NotificationEvent $event,
        public string $title,
        public array $fields,
        public string $url,
        public ?string $error = null,
    ) {}

    public static function for(Deployment $deployment, NotificationEvent $event): self
    {
        $project = $deployment->project;
        $verb = $deployment->type === DeploymentType::Rollback ? 'Rollback' : 'Deployment';

        $title = match ($event) {
            NotificationEvent::Started => "{$verb} started: {$project->name}",
            NotificationEvent::Succeeded => "{$verb} succeeded: {$project->name}",
            NotificationEvent::Failed => "{$verb} failed: {$project->name}",
            NotificationEvent::RolledBack => "Rolled back: {$project->name}",
        };

        $commit = $deployment->commit_hash !== null
            ? substr($deployment->commit_hash, 0, 7).($deployment->commit_message !== null ? ' '.$deployment->commit_message : '')
            : 'not known yet';

        $fields = [
            'Project' => $project->name,
            'Branch' => $project->branch,
            'Commit' => mb_strimwidth($commit, 0, 200, '…'),
            'Author' => $deployment->commit_author ?? 'unknown',
            'Triggered by' => $deployment->trigger->value === 'webhook' ? 'git push' : ($deployment->user?->name ?? 'Pushpilot'),
        ];

        $duration = $deployment->durationInSeconds();

        if ($event !== NotificationEvent::Started && $duration !== null) {
            $fields['Duration'] = $duration >= 60 ? intdiv($duration, 60).'m '.($duration % 60).'s' : $duration.'s';
        }

        return new self(
            $event,
            $title,
            $fields,
            route('deployments.show', $deployment),
            $event === NotificationEvent::Failed || $event === NotificationEvent::RolledBack ? $deployment->error_message : null,
        );
    }

    /**
     * One-line summary, used as the plain-text fallback.
     */
    public function summary(): string
    {
        return $this->title.' ('.$this->fields['Commit'].')';
    }

    /**
     * @return array{event: string, title: string, fields: array<string, string>, url: string, error: string|null}
     */
    public function toArray(): array
    {
        return [
            'event' => $this->event->value,
            'title' => $this->title,
            'fields' => $this->fields,
            'url' => $this->url,
            'error' => $this->error,
        ];
    }

    /**
     * @param  array{event: string, title: string, fields: array<string, string>, url: string, error: string|null}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(NotificationEvent::from($data['event']), $data['title'], $data['fields'], $data['url'], $data['error']);
    }
}
