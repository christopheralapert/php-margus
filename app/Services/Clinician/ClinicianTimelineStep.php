<?php

namespace App\Services\Clinician;

use App\Models\TimelineStep;

/** Timeline copy stored in the clinician review snapshot. */
final class ClinicianTimelineStep extends TimelineStep
{
    protected $fillable = ['procedure_id', 'phase', 'marker', 'title', 'body', 'short', 'sort'];

    public array $translatable = ['marker', 'title', 'body', 'short'];
}
