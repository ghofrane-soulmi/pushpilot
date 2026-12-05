<?php

namespace App\Domain\Activity;

use App\Domain\Activity\Models\Activity;
use App\Domain\Projects\Models\Project;
use App\Domain\Servers\Models\Server;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Records ACT-1 entries. Logging is best effort: a failure here is reported
 * but never breaks the action the user performed.
 */
final class ActivityLogger
{
    /**
     * @param  array<string, mixed>  $properties  names and labels only, never secret values
     */
    public function record(string $action, ?Model $subject = null, array $properties = [], ?User $user = null): void
    {
        try {
            $actor = $user ?? auth()->user();

            $activity = new Activity(['action' => $action, 'properties' => $properties === [] ? null : $properties]);
            $activity->user_id = $actor instanceof User ? $actor->id : null;
            $activity->project_id = $this->projectIdOf($subject);

            if ($subject !== null) {
                $activity->subject_type = $subject->getMorphClass();
                $activity->subject_id = $subject->getKey();
            }

            $activity->save();
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function projectIdOf(?Model $subject): ?int
    {
        return match (true) {
            $subject instanceof Project => $subject->id,
            $subject instanceof Server, $subject === null => null,
            default => is_int($subject->getAttribute('project_id')) ? $subject->getAttribute('project_id') : null,
        };
    }
}
