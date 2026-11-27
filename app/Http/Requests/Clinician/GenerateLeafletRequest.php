<?php

namespace App\Http\Requests\Clinician;

use App\Enums\LeafletFormat;
use App\Http\Requests\LeafletRequest;
use Illuminate\Validation\Rule;

class GenerateLeafletRequest extends LeafletRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('selected') && is_array($this->input('selected'))) {
            $notes = $this->input('entry_notes', []);
            $this->merge(['entries' => array_map(fn ($slug) => [
                'baseSlug' => $slug,
                'note' => is_array($notes) && is_string($slug) ? ($notes[$slug] ?? null) : null,
            ], $this->input('selected'))]);
        }
    }

    public function rules(): array
    {
        if ($this->routeIs('clinician.pdf')) {
            return ['format' => ['required', Rule::enum(LeafletFormat::class)], 'token' => ['required', 'string', 'size:40']];
        }

        $personal = parent::rules();

        return [
            'submission' => ['nullable', 'uuid'],
            'entries' => ['required', 'array', 'min:1', 'max:5'],
            'entries.*.baseSlug' => ['required', 'string', 'distinct', Rule::exists('procedures', 'slug')],
            'entries.*.note' => ['nullable', 'string', 'max:120', 'regex:/\A[\p{L}\p{M}\p{N}\p{P}\p{Zs}]*\z/u'],
            'circumstances' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
            'first_name' => $personal['first_name'],
            'date' => $personal['date'],
            'consent' => $personal['consent'],
        ];
    }
}
