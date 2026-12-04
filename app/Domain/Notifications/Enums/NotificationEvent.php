<?php

namespace App\Domain\Notifications\Enums;

use App\Domain\Deployments\Enums\DeploymentStatus;

/**
 * NOT-2: the moments a channel can be told about.
 */
enum NotificationEvent: string
{
    case Started = 'started';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case RolledBack = 'rolled_back';

    public static function forStatus(DeploymentStatus $status): ?self
    {
        return match ($status) {
            DeploymentStatus::Running => self::Started,
            DeploymentStatus::Succeeded => self::Succeeded,
            DeploymentStatus::Failed => self::Failed,
            DeploymentStatus::RolledBack => self::RolledBack,
            DeploymentStatus::Queued, DeploymentStatus::Cancelled => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Started => 'Deployment started',
            self::Succeeded => 'Deployment succeeded',
            self::Failed => 'Deployment failed',
            self::RolledBack => 'Rolled back',
        };
    }
}
