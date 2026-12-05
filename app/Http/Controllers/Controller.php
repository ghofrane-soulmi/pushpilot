<?php

namespace App\Http\Controllers;

use App\Domain\Activity\ActivityLogger;
use Illuminate\Database\Eloquent\Model;

abstract class Controller
{
    /**
     * ACT-1: record what the current user did. Names and labels only.
     *
     * @param  array<string, mixed>  $properties
     */
    protected function logActivity(string $action, ?Model $subject = null, array $properties = []): void
    {
        app(ActivityLogger::class)->record($action, $subject, $properties);
    }
}
