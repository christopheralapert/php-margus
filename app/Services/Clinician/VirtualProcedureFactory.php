<?php

namespace App\Services\Clinician;

use App\Enums\AdviceSection;
use App\Enums\ProcedureStatus;
use App\Models\AdviceItem;
use App\Models\Procedure;
use App\Models\TimelineStep;
use App\Services\Leaflet\LeafletDocument;
use App\Services\Leaflet\SharedAdvice;
use App\Services\Leaflet\ThemeColor;
use Carbon\CarbonImmutable;

final class VirtualProcedureFactory
{
    public function section(array $content, int $index = 0): array
    {
        $base = Procedure::with('category')->where('slug', $content['base_slug'])->firstOrFail();
        $procedure = new Procedure;
        $procedure->forceFill(['id' => -($index + 1), 'category_id' => $base->category_id, 'slug' => $base->slug, 'color' => $base->color, 'illustration_path' => $base->illustration_path, 'cover_illustration_path' => $base->cover_illustration_path, 'status' => ProcedureStatus::Draft]);
        foreach (['name' => 'name', 'summary' => 'summary', 'follow_up' => 'follow_up', 'search_keywords' => 'keywords'] as $field => $key) {
            $procedure->setTranslations($field, $content[$key]);
        }
        $procedure->setRelation('category', $base->category);
        $steps = [];
        foreach ($content['timeline'] as $i => $step) {
            $model = new TimelineStep($step + ['sort' => $i]);
            $model->id = -(($index + 1) * 1000 + $i + 1);
            $steps[] = $model;
        }
        $items = [];
        foreach ($content['advice'] as $section => $advice) {
            foreach ($advice as $item) {
                $model = new AdviceItem(['section' => $section, 'text' => ['et' => $item['et'], 'en' => $item['en']], 'merge_key' => $item['merge_key'] ?? null, 'sort' => count($items)]);
                $model->id = -(($index + 1) * 1000 + count($items) + 1);
                $items[] = $model;
            }
        }
        $procedure->setRelation('timelineSteps', collect($steps));
        $procedure->setRelation('adviceItems', collect($items));

        return ['procedure' => $procedure, 'theme' => new ThemeColor($procedure->themeColor())];
    }

    public function document(ClinicianContent $content, string $locale, ?string $firstName = null, ?string $date = null): LeafletDocument
    {
        $sections = [];
        foreach ($content->procedures as $i => $procedure) {
            $sections[] = $this->section($procedure, $i);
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

        return new LeafletDocument($locale, $firstName, $date ? CarbonImmutable::createFromFormat('!Y-m-d', $date) : null, $sections, $general, $sharedKeys, true, personalized: true);
    }
}
