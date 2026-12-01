<?php

namespace App\Services\Clinician;

use App\Enums\AdviceSection;
use App\Enums\TimelinePhase;

final readonly class ClinicianContent
{
    public const SHORT_LIMIT = 60;

    public const SUMMARY_SHORT_LIMIT = 90;

    /**
     * @param  array<string, mixed>  $procedure
     * @param  list<string>  $reviewFlags
     */
    public function __construct(public array $procedure, public array $reviewFlags) {}

    /** OpenAI strict schemas require every property, including nullable ones, to be required. */
    public static function schema(): array
    {
        $object = static fn (array $properties): array => ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
        $string = ['type' => 'string'];
        $item = $object(['text' => $string, 'merge_key' => ['type' => ['string', 'null']]]);
        $advice = [];
        foreach (AdviceSection::cases() as $section) {
            $advice[$section->value] = ['type' => 'array', 'items' => $item];
        }
        $optionalText = ['type' => ['string', 'null']];
        $step = $object(['phase' => ['type' => 'string', 'enum' => array_column(TimelinePhase::cases(), 'value')], 'marker' => $string, 'title' => $string, 'body' => $string, 'short' => $optionalText]);
        $procedure = $object(['ref' => $string, 'name' => $string, 'summary' => $string, 'summary_short' => $optionalText, 'follow_up' => $string, 'keywords' => $string, 'timeline' => ['type' => 'array', 'items' => $step, 'minItems' => 4, 'maxItems' => 4], 'advice' => $object($advice)]);

        return $object([
            'procedure' => $procedure,
            'review_flags' => ['type' => 'array', 'items' => $string],
        ]);
    }

    /** Validate untrusted provider output before normalizing it for rendering. */
    public static function matchesSchema(mixed $value, ?array $schema = null): bool
    {
        $schema ??= self::schema();
        $types = (array) $schema['type'];
        if (in_array('null', $types, true) && $value === null) {
            return true;
        }
        if (in_array('string', $types, true)) {
            return is_string($value) && (! isset($schema['enum']) || in_array($value, $schema['enum'], true));
        }
        if (! is_array($value)) {
            return false;
        }
        if (in_array('array', $types, true)) {
            if (! array_is_list($value) || count($value) < ($schema['minItems'] ?? 0) || count($value) > ($schema['maxItems'] ?? PHP_INT_MAX)) {
                return false;
            }
            foreach ($value as $item) {
                if (! self::matchesSchema($item, $schema['items'])) {
                    return false;
                }
            }

            return true;
        }
        if (! in_array('object', $types, true) || array_diff(array_keys($value), array_keys($schema['properties'])) !== []) {
            return false;
        }
        foreach ($schema['required'] as $key) {
            if (! array_key_exists($key, $value) || ! self::matchesSchema($value[$key], $schema['properties'][$key])) {
                return false;
            }
        }

        return true;
    }
}
