<?php

namespace App\Services\Clinician;

use App\Enums\AdviceSection;
use App\Enums\TimelinePhase;
use App\Models\Procedure;

final class ClinicianSafety
{
    private const DOSE = '/(?<![\p{L}\p{N}])\d+(?:[.,]\d+)?\s*(?:mg|ml|g|µg|mcg|tabl\.?|tablett(?:i)?|tablets?|pills?|kapsel|kapslit|capsules?)\b|\b\d+\s*(?:times a day|korda päevas)\b/iu';

    private const PAIN = ['et' => 'Kasuta valuvaigistit nii, nagu arst on määranud.', 'en' => 'Use pain relief as prescribed by your doctor.'];

    private const PRESCRIPTION_ADVICE = [
        'et' => '/\b(?:vastavalt\s+(?:hamba)?arsti\s+(?:juhistele|ettekirjutusele)|nagu\s+(?:hamba)?arst\s+on\s+(?:määranud|ette\s+kirjutanud)|(?:hamba)?arsti\s+juhiste\s+järgi)\b/iu',
        'en' => '/\bas\s+(?:prescribed|directed\s+by\s+(?:your|the)\s+(?:doctor|dentist))\b/iu',
    ];

    private const EMERGENCY = ['et' => 'Kui sul tekib hingamisraskus, rindkerevalu, tugev verejooks või minestus, helista 112.', 'en' => 'Call 112 if you develop difficulty breathing, chest pain, heavy bleeding or fainting.', 'merge_key' => 'general.red_flag_112'];

    public function sanitize(array $content, ?Procedure $base, bool $seedFallback = true): array
    {
        $base?->loadMissing(['timelineSteps', 'adviceItems']);
        $result = [];
        foreach (['name' => 'name', 'summary' => 'summary', 'follow_up' => 'follow_up', 'keywords' => 'search_keywords'] as $key => $field) {
            $result[$key] = $this->translation($content[$key] ?? [], $base?->getTranslations($field), $key === 'name' ? 180 : 1000);
        }
        $result['timeline'] = [];
        foreach (TimelinePhase::cases() as $phase) {
            $generated = collect(is_array($content['timeline'] ?? null) ? $content['timeline'] : [])->first(fn ($step) => is_array($step) && ($step['phase'] ?? null) === $phase->value) ?? [];
            $fallback = $base?->timelineSteps->first(fn ($step) => $step->phase === $phase);
            $step = ['phase' => $phase->value];
            foreach (['marker', 'title', 'body'] as $field) {
                $step[$field] = $this->translation($generated[$field] ?? [], $fallback?->getTranslations($field) ?? $base?->getTranslations('summary'), $field === 'body' ? 1000 : 180);
            }
            $result['timeline'][] = $step;
        }
        $result['advice'] = [];
        foreach (AdviceSection::cases() as $section) {
            $items = $content['advice'][$section->value] ?? [];
            $items = is_array($items) ? array_slice($items, 0, 12) : [];
            $fallback = $base?->adviceItems->first(fn ($item) => $item->section === $section);
            $translations = $fallback?->getTranslations('text') ?? $base?->getTranslations('summary');
            $result['advice'][$section->value] = [];
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $text = $this->translation($item, $translations, 1000);
                if ($section === AdviceSection::Pain && (
                    preg_match(self::PRESCRIPTION_ADVICE['et'], $text['et']) ||
                    preg_match(self::PRESCRIPTION_ADVICE['en'], $text['en'])
                )) {
                    continue;
                }
                if ($section === AdviceSection::RedFlag && $text === ['et' => self::EMERGENCY['et'], 'en' => self::EMERGENCY['en']]) {
                    continue;
                }
                $key = is_string($item['merge_key'] ?? null) ? $item['merge_key'] : null;
                $validKey = $key !== null
                    && $key !== self::EMERGENCY['merge_key']
                    && strlen($key) <= 80
                    && preg_match('/\A[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)*\z/', $key)
                    && is_string($item['et'] ?? null) && is_string($item['en'] ?? null)
                    && $text === ['et' => trim($item['et']), 'en' => trim($item['en'])];
                $result['advice'][$section->value][] = $text + ['merge_key' => $validKey ? $key : null];
            }
            if ($section === AdviceSection::Pain) {
                $result['advice']['pain'][] = self::PAIN + ['merge_key' => null];
            } elseif ($seedFallback && $base !== null && $result['advice'][$section->value] === []) {
                $result['advice'][$section->value][] = $this->translation([], $translations, 1000) + ['merge_key' => null];
            }
        }
        $result['advice']['red_flag'][] = self::EMERGENCY;

        return $result;
    }

    public function containsDose(string $text): bool
    {
        return preg_match(self::DOSE, $text) === 1;
    }

    public function isRequiredAdvice(string $text, string $locale): bool
    {
        return in_array($text, [self::PAIN[$locale], self::EMERGENCY[$locale]], true);
    }

    public function requiredAdvice(): array
    {
        return [
            'pain' => [self::PAIN + ['merge_key' => null]],
            'red_flag' => [self::EMERGENCY],
        ];
    }

    private function translation(mixed $value, ?array $fallback, int $limit): array
    {
        $result = [];
        foreach (['et', 'en'] as $locale) {
            $text = is_array($value) && is_string($value[$locale] ?? null) ? trim($value[$locale]) : '';
            if ($text === '') {
                if ($fallback === null) {
                    throw new ClinicianUnavailable('provider_output');
                }
                $text = trim((string) ($fallback[$locale] ?? ''));
            }
            if ($text === '' || preg_match(self::DOSE, $text)) {
                $text = self::PAIN[$locale];
            }
            $text = mb_substr($text, 0, $limit);
            // Truncation may create a new word boundary after a dose unit.
            $result[$locale] = preg_match(self::DOSE, $text) ? self::PAIN[$locale] : $text;
        }

        return $result;
    }
}
