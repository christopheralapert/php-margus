<?php

namespace App\Services\Clinician;

use App\Models\Procedure;

/** Procedure copy stored in the clinician review snapshot. */
final class ClinicianProcedure extends Procedure
{
    public array $translatable = ['name', 'summary', 'summary_short', 'review_note', 'search_keywords', 'follow_up'];
}
