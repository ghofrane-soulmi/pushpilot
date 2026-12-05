<?php

namespace App\Domain\Activity\Models;

use App\Domain\Projects\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry of the activity log (ACT-1). Properties hold names and labels
 * only: never secret values such as .env contents or keys.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $project_id
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string $action
 * @property array<string, mixed>|null $properties
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 * @property-read Project|null $project
 */
class Activity extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'activity_log';

    /**
     * @var list<string>
     */
    protected $fillable = ['action', 'properties'];

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
