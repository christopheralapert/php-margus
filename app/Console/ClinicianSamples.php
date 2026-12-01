<?php

namespace App\Console;

use App\Enums\AdviceSection;
use App\Enums\TimelinePhase;
use App\Services\Clinician\ClinicianContent;
use App\Services\Clinician\ClinicianInput;
use App\Services\Clinician\ClinicianSafety;
use App\Services\Clinician\DentalDetails;
use App\Services\Clinician\ProcedureEntry;
use App\Services\Clinician\VirtualProcedureFactory;
use Generator;

final class ClinicianSamples
{
    private const CASES = [
        'a-extraction' => ['extraction', ['extraction'], ['anaesthesia' => 'local']],
        'b-wisdom' => ['wisdom', ['wisdom'], ['teeth' => '38', 'location' => 'lower_left', 'sutures' => 'dissolvable', 'anaesthesia' => 'local']],
        'c-implant' => ['implant', ['implant'], ['teeth' => '36', 'location' => 'lower_left', 'anaesthesia' => 'local']],
        'd-root-canal' => ['root_canal', ['root_canal'], ['teeth' => '46', 'location' => 'lower_right', 'temporary_restoration' => 'yes', 'anaesthesia' => 'local']],
        'e-combined' => ['combined', ['extraction', 'bone_graft', 'implant'], ['teeth' => '36', 'location' => 'lower_left', 'anaesthesia' => 'local']],
        'f-frenectomy' => ['frenectomy', ['frenectomy'], ['location' => 'upper_front', 'anaesthesia' => 'local']],
        'g-sinus-implant' => ['sinus_implant', ['sinus_lift', 'implant'], ['teeth' => '26', 'location' => 'upper_left', 'anaesthesia' => 'local']],
    ];

    public function __construct(private readonly VirtualProcedureFactory $factory, private readonly ClinicianSafety $safety) {}

    public function documents(): Generator
    {
        foreach (self::CASES as $name => [$case, $procedures, $dental]) {
            $content = new ClinicianContent(
                array_map($this->procedure(...), $procedures, array_keys($procedures)),
                [$this->translation('review_flag')],
            );
            foreach (['et', 'en'] as $locale) {
                $entries = array_map(fn (string $procedure): ProcedureEntry => match ($procedure) {
                    'extraction' => new ProcedureEntry('tooth-extraction'),
                    'implant' => new ProcedureEntry('dental-implant'),
                    default => new ProcedureEntry(
                        null,
                        __("clinician_samples.{$procedure}.name", [], $locale),
                        $procedure === 'frenectomy' ? __('clinician_samples.frenectomy.entry_note', [], $locale) : null,
                    ),
                }, $procedures);
                $input = new ClinicianInput(
                    $locale, $entries, __("clinician_samples.{$case}.notes", [], $locale),
                    dental: DentalDetails::fromArray($dental + [
                        'medication' => __('clinician_samples.medication', [], $locale),
                        'follow_up' => __("clinician_samples.{$case}.follow_up", [], $locale),
                    ]),
                );
                $sections = [];
                foreach ($this->factory->catalogue($input) as $index => $base) {
                    $clean = $this->safety->sanitize($content->procedures[$index], $base, seedFallback: false);
                    $visual = $base ?? $this->factory->customVisual($this->factory->scrub($entries[$index]->customName, $input));
                    $sections[] = $this->factory->section($clean, $visual, $index);
                }

                yield "$name-$locale" => $this->factory->document($input, $sections, $content->reviewFlags);
            }
        }
    }

    private function procedure(string $key, int $index): array
    {
        $timeline = [];
        foreach (TimelinePhase::cases() as $step => $phase) {
            $timeline[] = [
                'phase' => $phase->value,
                'marker' => $this->translation("markers.$step"),
                'title' => $this->translation("$key.steps.$step.0"),
                'body' => $this->translation("$key.steps.$step.1"),
            ];
        }
        $advice = array_fill_keys(array_column(AdviceSection::cases(), 'value'), []);
        foreach (['do', 'dont', 'red_flag'] as $section) {
            $advice[$section][] = $this->translation("$key.$section") + ['merge_key' => null];
        }

        return [
            'ref' => 'p'.($index + 1),
            'name' => $this->translation("$key.name"),
            'summary' => $this->translation("$key.summary"),
            'follow_up' => $this->translation("$key.follow_up"),
            'keywords' => $this->translation("$key.name"),
            'timeline' => $timeline,
            'advice' => $advice,
        ];
    }

    private function translation(string $key): array
    {
        return ['et' => __("clinician_samples.$key", [], 'et'), 'en' => __("clinician_samples.$key", [], 'en')];
    }
}
