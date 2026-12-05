<?php

namespace App\Domain\Activity;

use App\Domain\Activity\Models\Activity;

/**
 * Turns an activity entry into a sentence for the activity page (ACT-1).
 */
final class ActivityDescription
{
    public static function for(Activity $activity): string
    {
        $p = $activity->properties ?? [];
        $name = self::text($p['name'] ?? null);
        $project = self::text($p['project'] ?? $activity->project?->name);

        return match ($activity->action) {
            'server.created' => "Added server {$name} (".self::text($p['host'] ?? null).')',
            'server.updated' => "Edited server {$name}",
            'server.deleted' => "Deleted server {$name}",
            'project.created' => "Created project {$name}",
            'project.updated' => "Changed the settings of {$name}",
            'project.deleted' => "Deleted project {$name}",
            'project.initialized' => ($p['successful'] ?? false) === true
                ? "Initialized {$project} on its server"
                : "Ran Initialize on {$project} (not fully successful)",
            'deployment.started' => "Deployed {$project}",
            'deployment.pushed' => "A git push deployed {$project} (".self::text($p['commit'] ?? null).')',
            'deployment.cancelled' => 'Cancelled deployment #'.self::text($p['deployment'] ?? $activity->subject_id),
            'rollback.started' => "Rolled {$project} back to release ".self::text($p['release'] ?? null),
            'environment.variable_set' => 'Set '.self::text($p['variable'] ?? null)." in the .env of {$project}",
            'environment.variable_removed' => 'Removed '.self::text($p['variable'] ?? null)." from the .env of {$project}",
            'environment.replaced' => "Replaced the .env of {$project} (".self::text($p['variables'] ?? 0).' variables)',
            'webhook_secret.generated' => "Generated a new webhook secret for {$project}",
            'notification_channel.added' => 'Added a '.self::text($p['type'] ?? null)." notification channel to {$project}",
            'notification_channel.removed' => 'Removed a '.self::text($p['type'] ?? null)." notification channel from {$project}",
            default => $activity->action,
        };
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : 'unknown';
    }
}
