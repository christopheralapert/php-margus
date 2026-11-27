<?php

namespace App\Services\Clinician;

/**
 * Clinician-entered input for generating an aftercare leaflet.
 *
 * Patient-identifying free text does not belong here; `notes` describe the
 * procedure(s) done ("2 sutures, left forearm"), not the patient.
 */
final readonly class ClinicianInput
{
    /**
     * @param  list<array{baseSlug: string, note: ?string}>  $entries  chosen procedures and optional per-procedure note
     */
    public function __construct(
        public string $locale,
        public array $entries,
        public ?string $notes = null,
        public ?string $firstName = null,
        public ?string $date = null,
        public ?string $circumstances = null,
    ) {}
}
