<?php

namespace App\Services\Clinician;

use App\Models\Procedure;
use App\Services\Leaflet\LeafletBuilder;
use App\Services\Leaflet\LeafletDocument;

/**
 * Deterministic generator with no network: it reuses the seeded procedures'
 * existing content via LeafletBuilder. Used in tests and as the default until
 * an LLM provider + API key are configured. Always marks the result DRAFT.
 */
final class FakeClinicianGenerator implements ClinicianLeafletGenerator
{
    public function __construct(private readonly LeafletBuilder $builder) {}

    public function generate(ClinicianInput $input): LeafletDocument
    {
        $slugs = array_values(array_filter(array_map(
            static fn (array $entry): string => (string) ($entry['baseSlug'] ?? ''),
            $input->entries,
        )));

        $ids = Procedure::query()->whereIn('slug', $slugs)->orderByRaw(
            'CASE slug '.implode(' ', array_map(
                static fn (string $slug, int $i): string => 'WHEN ? THEN '.$i,
                $slugs, array_keys($slugs),
            )).' END', $slugs,
        )->pluck('id')->all();

        return $this->builder->build(
            $ids, $input->locale, $input->firstName, $input->date,
            includeInactive: true, forceDraftMarks: true,
        );
    }
}
