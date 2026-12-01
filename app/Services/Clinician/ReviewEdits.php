<?php

namespace App\Services\Clinician;

use App\Enums\AdviceSection;
use App\Services\Chat\PiiScrubber;
use App\Services\Leaflet\LeafletDocument;
use Illuminate\Validation\ValidationException;

final class ReviewEdits
{
    public function __construct(private readonly ClinicianSafety $safety, private readonly PiiScrubber $scrubber) {}

    public function fields(LeafletDocument $doc): array
    {
        $sections = [];
        foreach ($doc->sections as $i => ['procedure' => $procedure]) {
            $fields = [];
            foreach (['name', 'summary', 'summary_short', 'follow_up'] as $field) {
                $fields["procedure_{$field}"] = [$procedure, $field, __('clinician.field_'.$field)];
            }
            foreach ($procedure->timelineSteps as $j => $step) {
                foreach (['marker', 'title', 'body', 'short'] as $field) {
                    $fields["timeline_{$j}_{$field}"] = [$step, $field, __('clinician.field_'.$field, ['number' => $j + 1])];
                }
            }
            foreach ($procedure->adviceItems as $j => $item) {
                $text = $item->getTranslation('text', $doc->locale);
                if ($this->safety->isRequiredAdvice($text, $doc->locale)
                    || ($item->section === AdviceSection::RedFlag && $item->merge_key === 'general.red_flag_112')) {
                    continue;
                }
                $fields["advice_{$j}"] = [$item, 'text', $item->section->label()];
            }
            $sections[$i] = $fields;
        }

        return $sections;
    }

    public function apply(LeafletDocument $doc, array $edits): array
    {
        foreach ($this->fields($doc) as $i => $fields) {
            foreach ($fields as $key => [$model, $field]) {
                if (! array_key_exists($key, $edits[$i] ?? [])) {
                    continue;
                }
                $value = $edits[$i][$key] ?? '';
                if ($value === '' && in_array($field, ['name', 'marker', 'title', 'body'], true) && filled($doc->text($model, $field))) {
                    throw ValidationException::withMessages(['edits' => __('clinician.required_edit')]);
                }
                $shortLimit = match ($field) {
                    'short' => ClinicianContent::SHORT_LIMIT,
                    'summary_short' => ClinicianContent::SUMMARY_SHORT_LIMIT,
                    default => null,
                };
                if ($value === $doc->text($model, $field, useFallbackLocale: $shortLimit === null)) {
                    continue;
                }
                if ($shortLimit !== null && filled($value) && ! $this->safety->isValidShort($value, $doc->locale, $shortLimit)) {
                    throw ValidationException::withMessages(["edits.$i.$key" => __('clinician.invalid_short', ['max' => $shortLimit])]);
                }
                if ($this->safety->isAsNeededMedication($value) || (in_array($field, ['text', 'body'], true) && $this->safety->isUnsafeAdvice($value, $doc->locale))) {
                    throw ValidationException::withMessages(["edits.$i.$key" => __('clinician.invalid_medication_advice')]);
                }
                if ($this->safety->containsDose($value) || (in_array($field, ['name', 'marker', 'title'], true) && mb_strlen($value) > 180)) {
                    throw ValidationException::withMessages(['edits' => __('clinician.invalid_edit')]);
                }
                $translations = $model->getTranslations($field);
                if (isset($translations['et'], $translations['en']) && $translations['et'] === $translations['en']) {
                    $model->setTranslations($field, ['et' => $value, 'en' => $value]);
                } else {
                    $model->setTranslation($field, $doc->locale, $value);
                }
                if ($field === 'text') {
                    $model->merge_key = null;
                }
            }
        }

        $instructions = $doc->clinicianInstructions;
        foreach ($instructions as $i => $instruction) {
            if (! array_key_exists($i, $edits['instructions'] ?? [])) {
                continue;
            }
            $value = $edits['instructions'][$i];
            if ($value === $instruction['text']) {
                continue;
            }
            if (blank($value)) {
                unset($instructions[$i]);
            } elseif ($this->safety->containsDose($value)) {
                throw ValidationException::withMessages(['edits.instructions.'.$i => __('clinician.validation.medication_dose')]);
            } else {
                $instructions[$i]['text'] = $this->scrubber->scrub($value, $doc->firstName);
            }
        }

        return array_values($instructions);
    }
}
