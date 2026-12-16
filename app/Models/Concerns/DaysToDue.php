<?php

namespace App\Models\Concerns;

/** $model->days_remaining for a model with a due_date: Project, CabinetTask, CabinetSubtask (a Cabinet counts to its own date). */
trait DaysToDue
{
    /**
     * Calendar days left until due_date (negative = overdue by that many days).
     */
    public function getDaysRemainingAttribute(): ?int
    {
        if (! $this->due_date) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($this->due_date, false);
    }
}
