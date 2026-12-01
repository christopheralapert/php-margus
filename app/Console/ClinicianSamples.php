<?php

namespace App\Console;

use App\Enums\AdviceSection;
use App\Enums\TimelinePhase;
use App\Models\Procedure;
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
        'h-six-procedures' => ['six', ['wisdom', 'frenectomy', 'iud', 'bone_graft', 'apicoectomy', 'filling'], ['teeth' => '38']],
    ];

    public function __construct(private readonly VirtualProcedureFactory $factory, private readonly ClinicianSafety $safety) {}

    public function documents(): Generator
    {
        foreach (self::CASES as $name => [$case, $procedures, $dental]) {
            $six = $case === 'six';
            foreach (['et', 'en'] as $locale) {
                $entries = array_map(fn (string $procedure): ProcedureEntry => match ($procedure) {
                    'extraction' => new ProcedureEntry('tooth-extraction'),
                    'implant' => new ProcedureEntry('dental-implant'),
                    'iud' => new ProcedureEntry('iud-insertion'),
                    default => new ProcedureEntry(
                        null,
                        $this->name($procedure, $locale, $six),
                        ! $six && $procedure === 'frenectomy' ? __('clinician_samples.frenectomy.entry_note', [], $locale) : null,
                    ),
                }, $procedures);
                $input = new ClinicianInput(
                    $locale, $entries, $six ? null : __("clinician_samples.{$case}.notes", [], $locale),
                    firstName: $six ? 'test' : null,
                    date: $six ? '2026-11-11' : null,
                    dental: DentalDetails::fromArray($dental + ($six ? [] : [
                        'medication' => __('clinician_samples.medication', [], $locale),
                        'follow_up' => __("clinician_samples.{$case}.follow_up", [], $locale),
                    ])),
                );
                $sections = [];
                foreach ($this->factory->catalogue($input) as $index => $base) {
                    $key = $procedures[$index];
                    $content = $key === 'iud' ? $this->catalogueContent($base) : $this->procedure($key, $six);
                    $clean = $this->safety->sanitize($content, $base, seedFallback: false);
                    $visual = $base ?? $this->factory->customVisual($this->factory->scrub($entries[$index]->customName, $input));
                    $sections[] = $this->factory->section($clean, $visual, $index);
                }

                yield "$name-$locale" => $this->factory->document($input, $sections, [__('clinician_samples.review_flag', [], $locale)]);
            }
        }
    }

    private function name(string $key, string $locale, bool $six): string
    {
        return match (true) {
            $six && $key === 'wisdom' => __('clinician.shortcuts.wisdom_tooth_extraction', [], $locale),
            in_array($key, ['apicoectomy', 'filling'], true) => __("clinician.shortcuts.$key", [], $locale),
            default => __("clinician_samples.$key.name", [], $locale),
        };
    }

    private function procedure(string $key, bool $six): array
    {
        $timeline = [];
        foreach (TimelinePhase::cases() as $step => $phase) {
            $timeline[] = [
                'phase' => $phase->value,
                'marker' => $six ? ['et' => (string) ($step + 1), 'en' => (string) ($step + 1)] : $this->translation("markers.$step"),
                'title' => $this->translation("$key.steps.$step.0"),
                'body' => $this->translation("$key.steps.$step.1"),
                'short' => $this->translation("$key.steps.$step.2", "$key.steps.$step.1"),
            ];
        }
        $advice = array_fill_keys(array_column(AdviceSection::cases(), 'value'), []);
        foreach (['do', 'dont', 'red_flag'] as $section) {
            $advice[$section][] = $this->translation("$key.$section") + ['merge_key' => null];
        }
        if ($key === 'frenectomy') {
            $advice['pain'][] = $this->translation('frenectomy.pain_paraphrase');
        }
        if ($six && in_array($key, ['wisdom', 'frenectomy', 'bone_graft', 'apicoectomy'], true)) {
            if ($key === 'wisdom') {
                $advice['do'] = [];
            }
            foreach (['do' => 'cold_compress', 'dont' => 'no_straw', 'eating' => 'soft_food', 'hygiene' => 'gentle_brushing'] as $section => $shared) {
                $advice[$section][] = $this->translation("shared.$shared") + ['merge_key' => "dental.$shared"];
            }
        }

        $name = ['et' => $this->name($key, 'et', $six), 'en' => $this->name($key, 'en', $six)];

        return [
            'name' => $name,
            'summary' => $this->translation("$key.summary"),
            'summary_short' => $this->translation("$key.summary_short", "$key.summary"),
            'follow_up' => $this->translation("$key.follow_up"),
            'keywords' => $name,
            'timeline' => $timeline,
            'advice' => $advice,
        ];
    }

    private function catalogueContent(Procedure $base): array
    {
        return [
            'summary_short' => $this->translation('iud.summary_short'),
            'timeline' => $base->timelineSteps->values()->map(fn ($step, int $index) => [
                'phase' => $step->phase->value,
                'short' => $this->translation("iud.short.$index"),
            ])->all(),
            'advice' => $base->adviceItems->groupBy('section.value')->map(fn ($items) => $items
                ->map(fn ($item) => $item->getTranslations('text') + ['merge_key' => $item->merge_key])->all())->all(),
        ];
    }

    private function translation(string $key, ?string $fallback = null): array
    {
        $translate = function (string $locale) use ($key, $fallback): string {
            $text = __("clinician_samples.$key", [], $locale);

            return $text === "clinician_samples.$key" && $fallback !== null ? __("clinician_samples.$fallback", [], $locale) : $text;
        };

        return ['et' => $translate('et'), 'en' => $translate('en')];
    }
}
