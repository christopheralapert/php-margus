<?php

namespace App\Services\Clinician;

use App\Enums\ProcedureStatus;
use App\Services\Leaflet\LeafletDocument;
use App\Services\Leaflet\ThemeColor;

/**
 * Deterministic generator with no network. Catalogue entries reuse their
 * existing content. Custom entries receive generic guidance for review.
 */
final class FakeClinicianGenerator implements ClinicianLeafletGenerator
{
    public function __construct(private readonly VirtualProcedureFactory $factory, private readonly ClinicianSafety $safety) {}

    public function generate(ClinicianInput $input): LeafletDocument
    {
        $sections = [];
        foreach ($this->factory->catalogue($input) as $i => $base) {
            if ($base !== null) {
                $procedure = (new ClinicianProcedure)->setRawAttributes($base->getAttributes())->setRelations($base->getRelations());
                $procedure->status = ProcedureStatus::Draft;
                $procedure->setRelation('timelineSteps', $base->timelineSteps->map(fn ($step) => (new ClinicianTimelineStep)->setRawAttributes($step->getAttributes())));
                $sections[] = ['procedure' => $procedure, 'theme' => new ThemeColor($procedure->themeColor())];

                continue;
            }

            $name = $this->factory->scrub($input->entries[$i]->customName, $input);
            $guidance = ['et' => __('clinician.custom_follow_up', [], 'et'), 'en' => __('clinician.custom_follow_up', [], 'en')];
            $sections[] = $this->factory->section([
                'name' => ['et' => $name, 'en' => $name],
                'summary' => $guidance,
                'follow_up' => $guidance,
                'keywords' => ['et' => $name, 'en' => $name],
                'timeline' => [],
                'advice' => $this->safety->requiredAdvice(),
            ], $this->factory->customVisual($name), $i);
        }

        return $this->factory->document($input, $sections);
    }
}
