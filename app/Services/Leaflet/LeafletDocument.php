<?php

namespace App\Services\Leaflet;

use App\Enums\AdviceSection;
use App\Enums\ProcedureStatus;
use App\Models\AdviceItem;
use App\Models\Procedure;
use App\Support\DateFormat;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

final readonly class LeafletDocument
{
    /** @param list<array{procedure: Procedure, theme: ThemeColor}> $sections
     * @param  list<AdviceItem>  $general
     * @param  list<string>  $sharedKeys
     * @param  list<array{label: string, text: string}>  $clinicianInstructions
     * @param  list<string>  $reviewFlags
     */
    public function __construct(
        public string $locale,
        public ?string $firstName,
        public ?CarbonImmutable $date,
        public array $sections,
        public array $general = [],
        private array $sharedKeys = [],
        public bool $forceDraftMarks = false,
        public bool $personalized = false,
        public array $clinicianInstructions = [],
        public array $reviewFlags = [],
        public ?SharedLeafletLink $share = null,
    ) {}

    /** @return array<string, Collection<int, AdviceItem>> */
    public function general(): array
    {
        $groups = [];
        foreach (AdviceSection::cases() as $section) {
            $items = collect($this->general)->where('section', $section)->values();
            if ($section !== AdviceSection::RedFlag && $items->isNotEmpty()) {
                $groups[$section->value] = $this->personalized
                    ? collect(AdviceDeduplicator::keepFirst($items, fn (AdviceItem $item) => $this->text($item, 'text')))
                    : $items;
            }
        }

        return $groups;
    }

    /** @return Collection<int, AdviceItem> */
    public function advice(Procedure $procedure, AdviceSection $section): Collection
    {
        return $procedure->adviceItems->where('section', $section)
            ->reject(fn (AdviceItem $item): bool => $section !== AdviceSection::RedFlag && in_array($item->merge_key, $this->sharedKeys, true))->values();
    }

    public function hasDraft(): bool
    {
        foreach ($this->sections as $section) {
            if ($section['procedure']->status === ProcedureStatus::Draft) {
                return true;
            }
        }

        return false;
    }

    public function showDraftMarks(): bool
    {
        return ! config('app.demo_mode') && $this->hasDraft() && ($this->forceDraftMarks || config('leaflet.show_draft_marks'));
    }

    public function text(?Model $model, string $field, bool $useFallbackLocale = true): ?string
    {
        return $model === null ? null : self::displayText($model->getTranslation($field, $this->locale, $useFallbackLocale) ?? '');
    }

    public static function displayText(string $text): string
    {
        if (! config('app.demo_mode')) {
            return $text;
        }

        return preg_replace('/^(?:(?:draft|sample|example|mustand|näide|näidis)\h*(?:[:–—-]\h*|(?=$))\s*)+/imu', '', $text);
    }

    public function title(): string
    {
        return __('wizard.leaflet_title', [], $this->locale);
    }

    public function treatmentTeeth(): ?string
    {
        $label = __('clinician.pdf.teeth', [], $this->locale);
        foreach ($this->clinicianInstructions as $instruction) {
            if ($instruction['label'] === $label && preg_match('/\A\d{2}(?:, \d{2})*\z/', $instruction['text'])) {
                return __('clinician.pdf.'.(str_contains($instruction['text'], ',') ? 'multiple_teeth' : 'single_tooth'), ['teeth' => $instruction['text']], $this->locale);
            }
        }

        return null;
    }

    public function formattedDate(): ?string
    {
        return DateFormat::date($this->date, $this->locale);
    }
}
