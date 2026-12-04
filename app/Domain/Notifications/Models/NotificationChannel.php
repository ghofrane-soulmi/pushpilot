<?php

namespace App\Domain\Notifications\Models;

use App\Domain\Notifications\Enums\ChannelType;
use App\Domain\Notifications\Enums\NotificationEvent;
use App\Domain\Projects\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where a project's deployment notifications go (NOT-1).
 *
 * @property int $id
 * @property int $project_id
 * @property ChannelType $type
 * @property string $target
 * @property list<string> $events
 * @property bool $enabled
 * @property-read Project $project
 */
class NotificationChannel extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = ['type', 'target', 'events', 'enabled'];

    /**
     * @var list<string>
     */
    protected $hidden = ['target'];

    protected function casts(): array
    {
        return [
            'type' => ChannelType::class,
            'target' => 'encrypted',
            'events' => 'array',
            'enabled' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function wants(NotificationEvent $event): bool
    {
        return $this->enabled && in_array($event->value, $this->events, true);
    }

    /**
     * Enough to recognise the channel without revealing the webhook token.
     */
    public function maskedTarget(): string
    {
        if ($this->type === ChannelType::Mail) {
            return $this->target;
        }

        $host = (string) parse_url($this->target, PHP_URL_HOST);

        return $host.'/…'.substr($this->target, -4);
    }
}
