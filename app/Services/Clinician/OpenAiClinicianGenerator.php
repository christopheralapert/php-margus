<?php

namespace App\Services\Clinician;

use App\Enums\TimelinePhase;
use App\Models\Procedure;
use App\Services\Chat\PiiScrubber;
use App\Services\Leaflet\LeafletDocument;
use Illuminate\Support\Facades\Http;
use Throwable;

final class OpenAiClinicianGenerator implements ClinicianLeafletGenerator
{
    public function __construct(private readonly ClinicianSafety $safety, private readonly VirtualProcedureFactory $factory, private readonly PiiScrubber $scrubber) {}

    public function generate(ClinicianInput $input): LeafletDocument
    {
        try {
            $bases = [];
            foreach ($input->entries as $entry) {
                $bases[] = Procedure::with(['category', 'timelineSteps', 'adviceItems'])->where('slug', $entry['baseSlug'])->firstOrFail();
            }
            if ($bases === []) {
                throw new ClinicianUnavailable;
            }
            $response = Http::withToken(config('clinician.openai.api_key'))->timeout(config('clinician.openai.timeout'))->asJson()->post(rtrim(config('clinician.openai.base_url'), '/').'/chat/completions', [
                'model' => config('clinician.openai.model'),
                'temperature' => 0.2,
                'messages' => [
                    ['role' => 'system', 'content' => 'Write GENERAL conservative aftercare leaflet content in Estonian (sina-form) and English for each supplied procedure. Output only JSON matching the schema. Never state medication names with a dose, mg, ml or frequency; say as prescribed by your doctor. Give exactly four timeline steps in order: first_24h, days_1_3, week_1, full_recovery. Each red_flag list must instruct calling 112. Content is DRAFT for clinician review. Incorporate each short procedure note and general notes where supplied. Do not invent patient-specific identifiers.'],
                    ['role' => 'user', 'content' => json_encode(['procedures' => array_map(fn ($entry) => ['base_slug' => $entry['baseSlug'], 'note' => isset($entry['note']) ? $this->scrubber->scrub($entry['note'], $input->firstName) : null], $input->entries), 'notes' => $input->notes !== null ? $this->scrubber->scrub($input->notes, $input->firstName) : null], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)],
                ],
                'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'leaflet', 'strict' => true, 'schema' => ClinicianContent::schema()]],
            ]);
            $response->throw();
            $raw = $response->json('choices.0.message.content');
            if (! is_string($raw)) {
                throw new ClinicianUnavailable;
            }
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (! ClinicianContent::matchesSchema($decoded) || count($decoded['procedures']) !== count($bases)) {
                throw new ClinicianUnavailable;
            }
            $clean = [];
            foreach ($bases as $i => $base) {
                $entry = $decoded['procedures'][$i];
                if (! is_array($entry) || ($entry['base_slug'] ?? null) !== $base->slug) {
                    throw new ClinicianUnavailable;
                }
                if (array_column($entry['timeline'], 'phase') !== array_column(TimelinePhase::cases(), 'value')) {
                    throw new ClinicianUnavailable;
                }
                $clean[] = $this->safety->sanitize($entry, $base);
            }

            return $this->factory->document(new ClinicianContent($clean), $input->locale, $input->firstName, $input->date);
        } catch (Throwable $e) {
            // Do not retain HTTP exceptions: they may contain clinician-entered text.
            throw new ClinicianUnavailable;
        }
    }
}
