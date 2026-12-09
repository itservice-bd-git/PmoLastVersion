<?php

namespace App\Models\Concerns;

use App\Services\ProjectLock;

/**
 * Blocks create/update/delete of this record while its Project is closed.
 * Uses the same activityProjectId() every logged model already defines.
 * A model may let an update through with editableWhenClosed() (ProjectDelivery: a round already delivered).
 */
trait GuardsClosedProject
{
    protected static function bootGuardsClosedProject(): void
    {
        foreach (['creating', 'updating', 'deleting'] as $event) {
            static::$event(function ($model) use ($event) {
                if ($event === 'updating' && method_exists($model, 'editableWhenClosed') && $model->editableWhenClosed()) {
                    return;
                }
                ProjectLock::assertOpen($model->activityProjectId());
            });
        }
    }
}
