<?php

namespace App\Http\Requests\Clinician;

use App\Enums\LeafletFormat;
use App\Http\Requests\LeafletRequest;
use App\Services\Clinician\ClinicianSafety;
use App\Services\Clinician\DentalDetails;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GenerateLeafletRequest extends LeafletRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('entries') && is_array($this->input('selected'))) {
            $notes = $this->input('entry_notes', []);
            $this->merge(['entries' => array_map(fn ($slug) => [
                'slug' => $slug,
                'note' => is_array($notes) && is_string($slug) ? ($notes[$slug] ?? null) : null,
            ], $this->input('selected'))]);
        }

        $entries = $this->input('entries');
        if (is_array($entries)) {
            foreach ($entries as &$entry) {
                if (is_array($entry) && filled($entry['slug'] ?? null)) {
                    unset($entry['name']);
                }
            }
            unset($entry);
            $this->merge(compact('entries'));
        }
    }

    public function rules(): array
    {
        if ($this->routeIs('clinician.pdf')) {
            return ['format' => ['required', Rule::enum(LeafletFormat::class)], 'token' => ['required', 'string', 'size:40']];
        }

        $personal = parent::rules();
        $noDose = static function (string $attribute, string $value, Closure $fail): void {
            if (app(ClinicianSafety::class)->containsDose($value)) {
                $fail(__('clinician.validation.medication_dose'));
            }
        };

        return [
            'submission' => ['nullable', 'uuid'],
            'entries' => ['required', 'array', 'list', 'min:1', 'max:6'],
            'entries.*' => ['array:slug,name,note'],
            'entries.*.slug' => ['bail', 'nullable', 'string', 'distinct:strict', Rule::exists('procedures', 'slug')->where('is_active', true)],
            'entries.*.name' => ['bail', 'required_without:entries.*.slug', 'nullable', 'string', 'min:2', 'max:120', 'regex:/\A[\p{L}\p{M}\p{N}\p{P}\p{Zs}]+\z/u', $noDose],
            'entries.*.note' => ['bail', 'nullable', 'string', 'max:300', $noDose],
            'dental' => ['nullable', 'array:teeth,location,sutures,temporary_restoration,anaesthesia,medication,follow_up'],
            'dental.teeth' => ['bail', 'nullable', 'string', function (string $attribute, string $value, Closure $fail): void {
                $teeth = DentalDetails::teethFromString($value);
                if ($teeth === [] || count($teeth) > 16 || array_filter($teeth, fn (string $tooth) => ! preg_match('/\A(?:[1-4][1-8]|[5-8][1-5])\z/', $tooth))) {
                    $fail(__('clinician.validation.teeth'));
                }
            }],
            'dental.location' => ['nullable', 'string', Rule::in(['upper_right', 'upper_left', 'lower_right', 'lower_left', 'upper_front', 'lower_front', 'multiple'])],
            'dental.sutures' => ['nullable', 'string', Rule::in(['none', 'dissolvable', 'removable'])],
            'dental.temporary_restoration' => ['nullable', 'string', Rule::in(['yes', 'no'])],
            'dental.anaesthesia' => ['nullable', 'string', Rule::in(['local', 'sedation', 'general', 'none'])],
            'dental.medication' => ['bail', 'nullable', 'string', 'max:500', $noDose],
            'dental.follow_up' => ['bail', 'nullable', 'string', 'max:300', $noDose],
            'circumstances' => ['bail', 'nullable', 'string', 'max:500', $noDose],
            'notes' => ['bail', 'nullable', 'string', 'max:500', $noDose],
            'first_name' => $personal['first_name'],
            'date' => $personal['date'],
            'consent' => $personal['consent'],
        ];
    }

    /** @return list<array{slug?: ?string, name?: ?string, note?: ?string}> */
    public function procedureEntries(): array
    {
        return self::uniqueEntries($this->validated('entries'));
    }

    public static function submittedProcedureCount(Request $request): int
    {
        if (! $request->has('entries')) {
            $selected = $request->input('selected');

            return is_array($selected) ? min(6, count($selected)) : 0;
        }

        $entries = $request->input('entries');
        if (! is_array($entries) || count($entries) > 6) {
            return 0;
        }

        // Session locking runs before validation. Only count entries with usable identifiers.
        return count(self::uniqueEntries(array_filter($entries, fn ($entry) => is_array($entry) && (
            is_string($entry['slug'] ?? null) ||
            (! isset($entry['slug']) && is_string($entry['name'] ?? null))
        ))));
    }

    private static function uniqueEntries(array $entries): array
    {
        return collect($entries)
            ->unique(fn (array $entry) => isset($entry['slug']) ? 'slug:'.$entry['slug'] : 'custom:'.mb_strtolower($entry['name']))
            ->values()
            ->all();
    }
}
