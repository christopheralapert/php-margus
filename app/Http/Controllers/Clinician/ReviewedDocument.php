<?php

namespace App\Http\Controllers\Clinician;

use App\Enums\AdviceSection;
use App\Models\AdviceItem;
use App\Models\Category;
use App\Services\Clinician\ClinicianProcedure;
use App\Services\Clinician\ClinicianTimelineStep;
use App\Services\Leaflet\LeafletDocument;
use App\Services\Leaflet\SharedAdvice;
use App\Services\Leaflet\SharedLeafletLink;
use App\Services\Leaflet\ThemeColor;
use Carbon\CarbonImmutable;

/** A JSON-compatible snapshot of the content shown for review. */
final class ReviewedDocument
{
    public static function capture(LeafletDocument $document): array
    {
        return [
            'locale' => $document->locale,
            'firstName' => $document->firstName,
            'date' => $document->date?->format('Y-m-d'),
            'forceDraftMarks' => $document->forceDraftMarks,
            'clinicianInstructions' => $document->clinicianInstructions,
            'reviewFlags' => $document->reviewFlags,
            'sections' => array_map(fn (array $section) => [
                'procedure' => $section['procedure']->getAttributes(),
                'category' => $section['procedure']->category->getAttributes(),
                'timeline' => $section['procedure']->timelineSteps->map(fn ($step) => $step->getAttributes())->all(),
                'advice' => $section['procedure']->adviceItems->map(fn ($item) => $item->getAttributes())->all(),
                'color' => $section['theme']->base(),
            ], $document->sections),
        ];
    }

    public static function restore(array $snapshot, ?SharedLeafletLink $share = null): LeafletDocument
    {
        $sections = [];
        foreach ($snapshot['sections'] as $section) {
            $procedure = (new ClinicianProcedure)->setRawAttributes($section['procedure']);
            $procedure->setRelation('category', (new Category)->setRawAttributes($section['category']));
            $procedure->setRelation('timelineSteps', collect($section['timeline'])->map(fn ($row) => (new ClinicianTimelineStep)->setRawAttributes($row)));
            $procedure->setRelation('adviceItems', collect($section['advice'])->map(fn ($row) => (new AdviceItem)->setRawAttributes($row)));
            $sections[] = ['procedure' => $procedure, 'theme' => new ThemeColor($section['color'])];
        }

        $sharedKeys = SharedAdvice::keys($sections);
        $general = [];
        $seen = [];
        foreach ($sections as ['procedure' => $procedure]) {
            foreach ($procedure->adviceItems as $item) {
                if ($item->section !== AdviceSection::RedFlag && in_array($item->merge_key, $sharedKeys, true) && ! isset($seen[$item->merge_key])) {
                    $general[] = $item;
                    $seen[$item->merge_key] = true;
                }
            }
        }

        return new LeafletDocument(
            $snapshot['locale'], $snapshot['firstName'] ?? null, isset($snapshot['date']) ? CarbonImmutable::createFromFormat('!Y-m-d', $snapshot['date']) : null,
            $sections, $general, $sharedKeys, $snapshot['forceDraftMarks'] ?? false, personalized: true,
            clinicianInstructions: $snapshot['clinicianInstructions'] ?? [],
            reviewFlags: $snapshot['reviewFlags'] ?? [],
            share: $share,
        );
    }

    public static function hash(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }
}
