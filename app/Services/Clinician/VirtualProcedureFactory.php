<?php

namespace App\Services\Clinician;

use App\Enums\AdviceSection;
use App\Enums\ProcedureStatus;
use App\Models\AdviceItem;
use App\Models\Category;
use App\Models\Procedure;
use App\Services\Chat\PiiScrubber;
use App\Services\Leaflet\LeafletDocument;
use App\Services\Leaflet\SharedAdvice;
use App\Services\Leaflet\ThemeColor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final class VirtualProcedureFactory
{
    public function __construct(private readonly PiiScrubber $scrubber) {}

    public function catalogue(ClinicianInput $input): array
    {
        $bySlug = Procedure::query()->active()->with(['category', 'timelineSteps', 'adviceItems'])
            ->whereIn('slug', array_column($input->entries, 'slug'))->get()->keyBy('slug');

        return array_map(
            fn (ProcedureEntry $entry) => $entry->isCustom() ? null : ($bySlug->get($entry->slug) ?? throw new ClinicianUnavailable),
            $input->entries,
        );
    }

    public function customVisual(string $name): Procedure
    {
        $visual = config('clinician.custom_visual');
        $category = Category::where('slug', $visual['category'])->first() ?? new Category([
            'slug' => $visual['category'],
            'name' => ['et' => __('clinician.shortcuts.dental', [], 'et'), 'en' => __('clinician.shortcuts.dental', [], 'en')],
            'color' => $visual['color'],
        ]);
        $base = new Procedure([
            'category_id' => $category->id,
            'slug' => 'custom-'.Str::slug($name),
            'color' => $visual['color'],
            'illustration_path' => $visual['illustration_path'],
        ]);
        $base->setRelation('category', $category);

        return $base;
    }

    public function section(array $content, Procedure $base, int $index = 0): array
    {
        $procedure = new ClinicianProcedure;
        $procedure->forceFill(['id' => -($index + 1), 'category_id' => $base->category_id, 'slug' => $base->slug, 'color' => $base->color, 'illustration_path' => $base->illustration_path, 'cover_illustration_path' => $base->cover_illustration_path, 'status' => ProcedureStatus::Draft]);
        foreach (['name' => 'name', 'summary' => 'summary', 'follow_up' => 'follow_up', 'search_keywords' => 'keywords'] as $field => $key) {
            $procedure->setTranslations($field, $content[$key]);
        }
        $procedure->setTranslations('summary_short', $content['summary_short'] ?? []);
        $procedure->setRelation('category', $base->category);
        $steps = [];
        foreach ($content['timeline'] as $i => $step) {
            $model = new ClinicianTimelineStep($step + ['sort' => $i]);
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

    public function document(ClinicianInput $input, array $sections, array $reviewFlags = []): LeafletDocument
    {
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

        $flags = array_map(fn (string $flag) => trim($this->scrub($flag, $input)), $reviewFlags);
        foreach ($input->entries as $entry) {
            if ($entry->isCustom()) {
                $flags[] = __('clinician.custom_review_flag', ['name' => $this->scrub($entry->customName, $input)], $input->locale);
            }
        }

        return new LeafletDocument(
            $input->locale, $input->firstName, $input->date ? CarbonImmutable::createFromFormat('!Y-m-d', $input->date) : null,
            $sections, $general, $sharedKeys, true, personalized: true,
            clinicianInstructions: $this->instructions($input, $sections),
            reviewFlags: array_values(array_unique(array_filter($flags, fn (string $flag) => filled($flag)))),
        );
    }

    public function scrub(?string $text, ClinicianInput $input): ?string
    {
        return $text === null ? null : $this->scrubber->scrub($text, $input->firstName);
    }

    private function instructions(ClinicianInput $input, array $sections): array
    {
        $instructions = [];
        $add = function (string $label, ?string $text) use (&$instructions, $input): void {
            if (filled($text)) {
                $instructions[] = ['label' => $label, 'text' => $this->scrub($text, $input)];
            }
        };
        $locale = $input->locale;
        // Scrub individual FDI values before joining so the phone pattern cannot match the list.
        $teeth = array_map(fn (string $tooth) => $this->scrub($tooth, $input), $input->dental->teeth);
        if ($teeth !== []) {
            $instructions[] = ['label' => __('clinician.pdf.teeth', [], $locale), 'text' => implode(', ', $teeth)];
        }
        foreach (['medication' => $input->dental->medication, 'follow_up' => $input->dental->followUp, 'notes' => $input->notes] as $key => $text) {
            $add(__('clinician.pdf.'.$key, [], $locale), $text);
        }
        foreach ($input->entries as $i => $entry) {
            $name = $entry->customName ?? $sections[$i]['procedure']->getTranslation('name', $locale);
            $add($this->scrub($name, $input), $entry->note);
        }

        return $instructions;
    }
}
