<?php

namespace App\Services\Clinician;

use App\Services\Leaflet\LeafletDocument;

/**
 * Turns clinician input into a ready-to-render LeafletDocument.
 *
 * Implementations MUST keep the app's safety rules: never state medication
 * doses ("as prescribed by your doctor"), always include a red-flag item that
 * says to call 112, and mark the result as DRAFT (forceDraftMarks) so a
 * clinician reviews it before it reaches a patient.
 */
interface ClinicianLeafletGenerator
{
    public function generate(ClinicianInput $input): LeafletDocument;
}
