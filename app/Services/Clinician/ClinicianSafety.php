<?php

namespace App\Services\Clinician;

use App\Enums\AdviceSection;
use App\Enums\TimelinePhase;
use App\Models\Procedure;
use App\Support\Sentences;

final class ClinicianSafety
{
    private const DOSE = '/(?<![\p{L}\p{N}])\d+(?:[.,]\d+)?\s*(?:mg|ml|g|µg|mcg|tabl\.?|tablett(?:i)?|tablets?|pills?|kapsel|kapslit|capsules?)\b|\b\d+\s*(?:times a day|korda päevas)\b/iu';

    private const PAIN = ['et' => 'Kasuta valuvaigistit nii, nagu arst on määranud.', 'en' => 'Use pain relief as prescribed by your doctor.'];

    private const PRESCRIPTION_ADVICE = [
        'et' => '/\b(?:vastavalt\s+(?:hamba)?arsti\s+(?:juhistele|ettekirjutusele)|nagu\s+(?:hamba)?arst\s+on\s+(?:määranud|ette\s+kirjutanud)|(?:hamba)?arsti\s+juhiste\s+järgi)\b/iu',
        'en' => '/\bas\s+(?:prescribed|directed\s+by\s+(?:your|the)\s+(?:doctor|dentist))\b/iu',
    ];

    private const PAIN_RELIEF = '/valuvaigist|pain[\s-]*killer|pain\s+relief|analge[es]/iu';

    private const MEDICATION = '/\b(?:ravim(?:[iet]\p{L}*)?|(?:valu|antibiootikumi)?tablett\p{L}*|medicines?|medications?|drugs?|tablets?|pills?|antibioti\p{L}*|ibuprofe[en]\p{L}*|paracetamol\p{L}*|acetaminophen|aspiri\p{L}*)\b/iu';

    private const AS_NEEDED = '/\b(?:as[\s-]+needed|when\s+needed|vajadusel|vastavalt\s+vajadusele)\b/iu';

    private const PRESCRIBER = '/arst|doctor|dentist|ettekirjut|määra|prescri|direct/iu';

    private const EMERGENCY = ['et' => 'Kui sul tekib hingamisraskus, rindkerevalu, tugev verejooks või minestus, helista 112.', 'en' => 'Call 112 if you develop difficulty breathing, chest pain, heavy bleeding or fainting.', 'merge_key' => 'general.red_flag_112'];

    public function sanitize(array $content, ?Procedure $base, bool $seedFallback = true, ?string $displayLocale = null): array
    {
        $base?->loadMissing(['timelineSteps', 'adviceItems']);
        $result = [];
        foreach (['name' => 'name', 'summary' => 'summary', 'follow_up' => 'follow_up', 'keywords' => 'search_keywords'] as $key => $field) {
            $result[$key] = $this->translation($content[$key] ?? [], $base?->getTranslations($field), $key === 'name' ? 180 : 1000, $displayLocale);
        }
        $result['summary_short'] = $this->shortTranslations($content['summary_short'] ?? null, $displayLocale, ClinicianContent::SUMMARY_SHORT_LIMIT);
        $result['timeline'] = [];
        foreach (TimelinePhase::cases() as $phase) {
            $generated = collect(is_array($content['timeline'] ?? null) ? $content['timeline'] : [])->first(fn ($step) => is_array($step) && ($step['phase'] ?? null) === $phase->value) ?? [];
            $fallback = $base?->timelineSteps->first(fn ($step) => $step->phase === $phase);
            $step = ['phase' => $phase->value];
            foreach (['marker', 'title', 'body'] as $field) {
                $step[$field] = $this->translation($generated[$field] ?? [], $fallback?->getTranslations($field) ?? $base?->getTranslations('summary'), $field === 'body' ? 1000 : 180, $displayLocale, timelineBody: $field === 'body');
            }
            $step['short'] = $this->shortTranslations($generated['short'] ?? null, $displayLocale);
            $result['timeline'][] = $step;
        }
        $required = $this->requiredAdvice($displayLocale);
        $emergency = $required['red_flag'][0];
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
                $original = $displayLocale === null ? $item : $this->sameText($item['text']);
                if ($this->hasUnsafeAdvice($original, $displayLocale)) {
                    continue;
                }
                $text = $this->translation($original, $translations, 1000, $displayLocale);
                if ($this->hasUnsafeAdvice($text, $displayLocale)) {
                    continue;
                }
                if ($section === AdviceSection::RedFlag && $text + ['merge_key' => self::EMERGENCY['merge_key']] === $emergency) {
                    continue;
                }
                $key = is_string($item['merge_key'] ?? null) ? $item['merge_key'] : null;
                $validKey = $key !== null
                    && $key !== self::EMERGENCY['merge_key']
                    && strlen($key) <= 80
                    && preg_match('/\A[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)*\z/', $key)
                    && is_string($original['et'] ?? null) && is_string($original['en'] ?? null)
                    && $text === ['et' => trim($original['et']), 'en' => trim($original['en'])];
                $result['advice'][$section->value][] = $text + ['merge_key' => $validKey ? $key : null];
            }
            if ($section === AdviceSection::Pain) {
                $result['advice']['pain'][] = $required['pain'][0];
            } elseif ($seedFallback && $base !== null && $result['advice'][$section->value] === [] && ! $this->hasUnsafeAdvice($translations, $displayLocale)) {
                $result['advice'][$section->value][] = $this->translation([], $translations, 1000, $displayLocale) + ['merge_key' => null];
            }
        }
        $result['advice']['red_flag'][] = $required['red_flag'][0];

        return $result;
    }

    public function containsDose(string $text): bool
    {
        return preg_match(self::DOSE, $text) === 1;
    }

    public function isAsNeededMedication(string $text): bool
    {
        return preg_match(self::AS_NEEDED, $text) && (preg_match(self::PAIN_RELIEF, $text) || preg_match(self::MEDICATION, $text));
    }

    public function isUnsafeAdvice(string $text, string $locale): bool
    {
        return $this->containsDose($text)
            || $this->isAsNeededMedication($text)
            || preg_match(self::PRESCRIPTION_ADVICE[$locale], $text)
            || (preg_match(self::PAIN_RELIEF, $text) && preg_match(self::PRESCRIBER, $text));
    }

    public function isValidShort(string $text, string $locale, int $limit = ClinicianContent::SHORT_LIMIT): bool
    {
        return mb_strlen($text) <= $limit
            && ! str_contains($text, '…')
            && ! str_contains($text, '...')
            && Sentences::isComplete($text)
            && count(Sentences::split($text, $locale)) === 1
            && ! $this->isUnsafeAdvice($text, $locale);
    }

    private function hasUnsafeAdvice(array $translations, ?string $displayLocale): bool
    {
        foreach ($displayLocale === null ? ['et', 'en'] : [$displayLocale] as $locale) {
            if (is_string($translations[$locale] ?? null) && $this->isUnsafeAdvice($translations[$locale], $locale)) {
                return true;
            }
        }

        return false;
    }

    private function shortTranslations(mixed $value, ?string $displayLocale, int $limit = ClinicianContent::SHORT_LIMIT): array
    {
        $result = [];
        foreach ($displayLocale === null ? ['et', 'en'] : [$displayLocale] as $locale) {
            $original = is_string($value) ? $value : ($value[$locale] ?? null);
            $text = is_string($original) ? trim($original) : '';
            $result[$locale] = $this->isValidShort($text, $locale, $limit) ? $text : '';
        }

        return $displayLocale === null ? $result : $this->sameText($result[$displayLocale]);
    }

    public function isRequiredAdvice(string $text, string $locale): bool
    {
        return in_array($text, [self::PAIN[$locale], self::EMERGENCY[$locale]], true);
    }

    public function requiredAdvice(?string $displayLocale = null): array
    {
        return [
            'pain' => [($displayLocale === null ? self::PAIN : $this->sameText(self::PAIN[$displayLocale])) + ['merge_key' => null]],
            'red_flag' => [$displayLocale === null ? self::EMERGENCY : $this->sameText(self::EMERGENCY[$displayLocale]) + ['merge_key' => self::EMERGENCY['merge_key']]],
        ];
    }

    private function sameText(string $text): array
    {
        return ['et' => $text, 'en' => $text];
    }

    private function translation(mixed $value, ?array $fallback, int $limit, ?string $displayLocale, bool $timelineBody = false): array
    {
        $result = [];
        foreach ($displayLocale === null ? ['et', 'en'] : [$displayLocale] as $locale) {
            $original = is_string($value) ? $value : ($value[$locale] ?? null);
            $text = is_string($original) ? trim($original) : '';
            if ($text === '') {
                if ($fallback === null) {
                    throw new ClinicianUnavailable('provider_output');
                }
                $text = trim((string) ($fallback[$locale] ?? ''));
            }
            $clean = $this->filterSentences($text, $locale, $timelineBody);
            if ($clean === '' && ! $timelineBody && $displayLocale === null && $this->containsDose($text)) {
                $clean = $this->filterSentences(trim((string) ($fallback[$locale] ?? '')), $locale, false);
            }
            $text = trim(mb_substr($clean, 0, $limit));
            // Truncation may create a new word boundary after a dose unit.
            if ($text !== $clean) {
                $text = $this->filterSentences($text, $locale, $timelineBody);
            }
            if ($text === '') {
                throw new ClinicianUnavailable('provider_output');
            }
            $result[$locale] = $text;
        }

        return $displayLocale === null ? $result : $this->sameText($result[$displayLocale]);
    }

    private function filterSentences(string $text, string $locale, bool $timelineBody): string
    {
        $unsafe = fn (string $sentence): bool => $timelineBody
            ? $this->isUnsafeAdvice($sentence, $locale)
            : $this->containsDose($sentence) || $this->isAsNeededMedication($sentence);
        if (! $unsafe($text)) {
            return $text;
        }
        $sentences = Sentences::split($text, $locale);
        $safe = array_filter($sentences, fn (string $sentence): bool => ! $unsafe($sentence));

        return count($safe) === count($sentences) ? $text : implode(' ', $safe);
    }
}
