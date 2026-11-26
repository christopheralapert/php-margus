<?php

namespace Tests\Feature\Clinician;

use App\Enums\AdviceSection;
use App\Enums\ProcedureStatus;
use App\Models\Procedure;
use App\Services\Clinician\ClinicianContent;
use App\Services\Clinician\ClinicianInput;
use App\Services\Clinician\ClinicianLeafletGenerator;
use App\Services\Clinician\ClinicianSafety;
use App\Services\Clinician\ClinicianUnavailable;
use App\Services\Clinician\FakeClinicianGenerator;
use App\Services\Clinician\OpenAiClinicianGenerator;
use App\Services\Clinician\VirtualProcedureFactory;
use App\Services\Leaflet\PdfRenderer;
use App\Support\Settings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

final class GeneratorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['clinician.openai.api_key' => 'test-token', 'clinician.openai.model' => 'test-model', 'clinician.openai.base_url' => 'https://example.test/v1']);
        Http::preventStrayRequests();
    }

    private function generated(): array
    {
        $base = Procedure::with(['timelineSteps', 'adviceItems'])->where('slug', 'tooth-extraction')->firstOrFail();
        $timeline = $base->timelineSteps->map(fn ($step) => ['phase' => $step->phase->value, 'marker' => $step->getTranslations('marker'), 'title' => $step->getTranslations('title'), 'body' => $step->getTranslations('body')])->all();
        $advice = [];
        foreach (AdviceSection::cases() as $section) {
            $advice[$section->value] = $base->adviceItems->where('section', $section)->map(fn ($item) => $item->getTranslations('text') + ['merge_key' => $item->merge_key])->values()->all();
        }

        return ['base_slug' => $base->slug, 'name' => ['et' => 'Uus protseduur', 'en' => 'Generated procedure'], 'summary' => ['et' => 'Uus kokkuvõte', 'en' => 'Generated summary'], 'follow_up' => $base->getTranslations('follow_up'), 'keywords' => $base->getTranslations('search_keywords'), 'timeline' => $timeline, 'advice' => $advice];
    }

    public function test_virtual_document_renders_and_inherits_visual_identity(): void
    {
        $base = Procedure::with('category')->where('slug', 'tooth-extraction')->firstOrFail();
        $content = app(ClinicianSafety::class)->sanitize($this->generated(), $base);
        $doc = app(VirtualProcedureFactory::class)->document(new ClinicianContent([$content]), 'en', 'Mari', '2026-11-26');
        $virtual = $doc->sections[0]['procedure'];
        $this->assertFalse($virtual->exists);
        $this->assertTrue($virtual->timelineSteps->every(fn ($step) => ! $step->exists));
        $this->assertTrue($virtual->adviceItems->every(fn ($item) => ! $item->exists));
        $this->assertSame($base->category_id, $virtual->category->id);
        $this->assertSame($base->illustration_path, $virtual->illustration_path);
        $this->assertSame($base->cover_illustration_path, $virtual->cover_illustration_path);
        $this->assertSame($base->themeColor(), $virtual->themeColor());
        $this->assertTrue($doc->showDraftMarks());
        $html = view('pdf.a5.document', ['doc' => $doc, 'settings' => app(Settings::class), 'printMode' => false, 'categoryProof' => false, 'notesPages' => 0])->render();
        $this->assertStringContainsString('Generated procedure', $html);
        $this->assertStringContainsString('Generated summary', $html);
        $this->assertStringStartsWith('%PDF', app(PdfRenderer::class)->render($doc));
    }

    public function test_safety_replaces_doses_in_all_fields_and_restores_translations_and_emergency(): void
    {
        $base = Procedure::with(['timelineSteps', 'adviceItems'])->where('slug', 'tooth-extraction')->firstOrFail();
        $input = $this->generated();
        $input['name']['et'] = '';
        $input['summary']['en'] = 'Take 20 mg of medicine';
        $input['advice']['pain'] = [['et' => 'Võta 2 korda päevas', 'en' => 'Take 2 times a day', 'merge_key' => null]];
        $input['advice']['red_flag'] = [];
        $result = app(ClinicianSafety::class)->sanitize($input, $base);
        $this->assertSame($base->getTranslation('name', 'et'), $result['name']['et']);
        $this->assertStringNotContainsString('20 mg', $result['summary']['en']);
        $this->assertCount(1, $result['advice']['pain']);
        $this->assertSame('Use pain relief as prescribed by your doctor.', $result['advice']['pain'][0]['en']);
        $this->assertStringContainsString('helista 112', json_encode($result['advice']['red_flag'], JSON_UNESCAPED_UNICODE));
        $this->assertCount(4, $result['timeline']);
    }

    public function test_shared_seed_advice_is_merged_across_virtual_sections(): void
    {
        $base = Procedure::with(['timelineSteps', 'adviceItems'])->where('slug', 'tooth-extraction')->firstOrFail();
        $content = app(ClinicianSafety::class)->sanitize($this->generated(), $base);
        $doc = app(VirtualProcedureFactory::class)->document(new ClinicianContent([$content, $content]), 'en');
        $this->assertNotEmpty($doc->general);
        $this->assertContains('general.hydrate', array_map(fn ($item) => $item->merge_key, $doc->general));
        $this->assertFalse($doc->advice($doc->sections[0]['procedure'], AdviceSection::Eating)->contains(fn ($item) => $item->merge_key === 'general.hydrate'));
    }

    public function test_openai_request_and_fake_generator(): void
    {
        $payload = $this->generated();
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['procedures' => [$payload]])]]]])]);
        Log::spy();
        config(['clinician.provider' => 'openai']);
        $this->assertInstanceOf(OpenAiClinicianGenerator::class, app(ClinicianLeafletGenerator::class));
        $input = new ClinicianInput('en', [['baseSlug' => 'tooth-extraction', 'note' => 'private clinical note']]);
        $doc = app(ClinicianLeafletGenerator::class)->generate($input);
        $this->assertSame('Generated procedure', $doc->sections[0]['procedure']->getTranslation('name', 'en'));
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer test-token') && $request['model'] === 'test-model' && $request['response_format']['type'] === 'json_schema' && $request['response_format']['json_schema']['strict'] === true);
        Log::shouldNotHaveReceived('log');
        Log::shouldNotHaveReceived('error');
        $this->assertTrue(app(FakeClinicianGenerator::class)->generate($input)->showDraftMarks());
    }

    public function test_failed_or_malformed_responses_are_unavailable(): void
    {
        $input = new ClinicianInput('et', [['baseSlug' => 'tooth-extraction', 'note' => null]]);
        foreach ([Http::response('failure', 500), Http::response(['choices' => [['message' => ['content' => '{']]]])] as $response) {
            Http::fake(['*' => $response]);
            try {
                app(OpenAiClinicianGenerator::class)->generate($input);
                $this->fail('Expected ClinicianUnavailable');
            } catch (ClinicianUnavailable $exception) {
                $this->assertNull($exception->getPrevious());
            }
        }
    }

    public function test_fake_generator_marks_published_sources_as_draft_without_mutating_them(): void
    {
        $base = Procedure::where('slug', 'tooth-extraction')->firstOrFail();
        $base->update(['status' => ProcedureStatus::Published]);
        config(['leaflet.show_draft_marks' => false]);

        $doc = app(FakeClinicianGenerator::class)->generate(new ClinicianInput('en', [['baseSlug' => $base->slug, 'note' => null]]));

        $this->assertTrue($doc->showDraftMarks());
        $this->assertSame(ProcedureStatus::Draft, $doc->sections[0]['procedure']->status);
        $this->assertSame(ProcedureStatus::Published, $base->fresh()->status);
    }

    public function test_openai_scrubs_identifiers_from_both_notes(): void
    {
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['procedures' => [$this->generated()]])]]]])]);
        $input = new ClinicianInput('en', [['baseSlug' => 'tooth-extraction', 'note' => 'Mari: left side, mari@example.test']], 'Mari, call +372 555 12345', 'Mari');
        app(OpenAiClinicianGenerator::class)->generate($input);

        Http::assertSent(function (Request $request): bool {
            $content = $request['messages'][1]['content'];

            return ! str_contains($content, 'Mari') && ! str_contains($content, 'mari@example.test')
                && ! str_contains($content, '555 12345') && str_contains($content, 'left side');
        });
    }

    public function test_openai_rejects_invalid_schema_and_duplicate_timeline_phases(): void
    {
        $input = new ClinicianInput('en', [['baseSlug' => 'tooth-extraction', 'note' => null]]);
        $missing = $this->generated();
        unset($missing['summary']);
        $badPhases = $this->generated();
        $badPhases['timeline'][1]['phase'] = $badPhases['timeline'][0]['phase'];

        foreach ([$missing, $badPhases] as $payload) {
            Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['procedures' => [$payload]])]]]])]);
            try {
                app(OpenAiClinicianGenerator::class)->generate($input);
                $this->fail('Expected ClinicianUnavailable');
            } catch (ClinicianUnavailable $exception) {
                $this->assertNull($exception->getPrevious());
            }
        }
    }

    public function test_safety_checks_truncated_text_for_dose_patterns(): void
    {
        $base = Procedure::where('slug', 'tooth-extraction')->firstOrFail();
        $payload = $this->generated();
        // The untrimmed suffix is not a unit, but the first 180 characters are.
        $payload['name']['en'] = str_repeat('x', 175).' 5 mgg';
        $result = app(ClinicianSafety::class)->sanitize($payload, $base);

        $this->assertSame('Use pain relief as prescribed by your doctor.', $result['name']['en']);
    }
}
