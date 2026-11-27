<?php

namespace Tests\Feature\Clinician;

use App\Enums\ConsentPurpose;
use App\Enums\LeafletFormat;
use App\Enums\ProcedureStatus;
use App\Http\Controllers\Clinician\ReviewedDocument;
use App\Models\Procedure;
use App\Models\User;
use App\Services\Clinician\ClinicianInput;
use App\Services\Clinician\ClinicianLeafletGenerator;
use App\Services\Leaflet\RendersPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class ClinicianTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_access_and_form(): void
    {
        $admin = $this->admin();
        config(['clinician.enabled' => false]);
        $this->actingAs($admin)->get('/et/clinician')->assertNotFound();
        config(['clinician.enabled' => true, 'clinician.common_procedures' => ['test-one']]);
        Procedure::factory()->create(['slug' => 'test-one']);
        auth()->logout();
        $this->get('/et/clinician')->assertRedirect('/et/login');
        $this->actingAs(User::factory()->create())->get('/et/clinician')->assertForbidden();
        $this->actingAs($admin)->get('/et/clinician')->assertOk()->assertSee('test-one')->assertSee(__('clinician.disclaimer'));
    }

    public function test_preview_validation_and_draft(): void
    {
        config(['clinician.enabled' => true, 'leaflet.show_draft_marks' => false]);
        $procedures = Procedure::factory()->published()->count(6)->create();
        $this->actingAs($this->admin());
        $entries = $procedures->map(fn ($p) => ['baseSlug' => $p->slug])->all();
        $this->post('/en/clinician/preview', ['entries' => array_slice($entries, 0, 2)])->assertOk()->assertSee('DRAFT')->assertSee('Sample procedure')->assertSee(__('wizard.draft', [], 'en'));
    }

    public function test_validation_rejects_invalid_entries(): void
    {
        config(['clinician.enabled' => true]);
        $procedures = Procedure::factory()->count(6)->create();
        $entries = $procedures->map(fn ($p) => ['baseSlug' => $p->slug])->all();
        $this->actingAs($this->admin());
        $this->post('/en/clinician/preview', [])->assertSessionHasErrors('entries');
        $this->post('/en/clinician/preview', ['entries' => $entries])->assertSessionHasErrors('entries');
        $this->post('/en/clinician/preview', ['entries' => [['baseSlug' => 'missing']]])->assertSessionHasErrors('entries.0.baseSlug');
        $this->post('/en/clinician/preview', ['entries' => [['baseSlug' => $procedures[0]->slug, 'note' => "bad\ntext"]]])->assertSessionHasErrors('entries.0.note');
    }

    public function test_checkbox_fallback_keeps_selected_notes_and_parses_date(): void
    {
        config(['clinician.enabled' => true]);
        $procedure = Procedure::factory()->create();
        $this->actingAs($this->admin())->post('/en/clinician/preview', [
            'selected' => [$procedure->slug],
            'entry_notes' => [$procedure->slug => 'Left side'],
            'date' => now()->format('d/m/Y'),
            'consent' => '1',
        ])->assertOk()->assertSessionHas('clinician.entries.0.note', 'Left side')
            ->assertSessionHas('clinician.date', now()->format('Y-m-d'));
    }

    public function test_downloads_and_clears_session(): void
    {
        config(['clinician.enabled' => true]);
        Storage::fake('local');
        $procedure = Procedure::factory()->withContent()->create();
        $this->actingAs($this->admin());
        foreach (['a5', 'trifold'] as $format) {
            $this->post('/et/clinician/preview', ['entries' => [['baseSlug' => $procedure->slug]]])->assertOk();
            $response = $this->post('/et/clinician/pdf', ['format' => $format, 'token' => session('clinician.token')])->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'no-store, private')->assertSessionMissing('clinician');
            $this->assertStringStartsWith('%PDF', $response->streamedContent());
            $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        }
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_patient_details_require_recorded_consent(): void
    {
        config(['clinician.enabled' => true]);
        $procedure = Procedure::factory()->create();
        $this->actingAs($this->admin());
        $input = ['entries' => [['baseSlug' => $procedure->slug]], 'first_name' => 'Mari'];
        $this->post('/et/clinician/preview', $input)->assertSessionHasErrors('consent');
        $this->post('/et/clinician/preview', $input + ['consent' => '1'])->assertOk();
        $this->assertDatabaseHas('consents', ['user_id' => auth()->id(), 'purpose' => ConsentPurpose::PersonalisedLeaflet->value]);
    }

    public function test_stale_preview_token_cannot_download_newer_document(): void
    {
        config(['clinician.enabled' => true]);
        $procedure = Procedure::factory()->create();
        $this->actingAs($this->admin());
        $input = ['entries' => [['baseSlug' => $procedure->slug]]];
        $this->post('/et/clinician/preview', $input)->assertOk();
        $stale = session('clinician.token');
        $this->post('/et/clinician/preview', $input)->assertOk();
        $this->post('/et/clinician/pdf', ['format' => 'a5', 'token' => $stale])->assertRedirect();
        $this->assertNotSame($stale, session('clinician.token'));
    }

    public function test_download_reuses_the_reviewed_snapshot_without_generating_again(): void
    {
        config(['clinician.enabled' => true]);
        $procedure = Procedure::factory()->withContent()->create();
        $input = new ClinicianInput('et', [['baseSlug' => $procedure->slug, 'note' => null]]);
        $document = app(ClinicianLeafletGenerator::class)->generate($input);
        $this->mock(ClinicianLeafletGenerator::class)->shouldReceive('generate')->once()->andReturn($document);
        $this->actingAs($this->admin())->post('/et/clinician/preview', ['entries' => [['baseSlug' => $procedure->slug]]])->assertOk();
        $snapshot = session('clinician.snapshot');
        $restored = ReviewedDocument::restore(json_decode(json_encode($snapshot, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));
        $this->assertSame($document->sections[0]['procedure']->getTranslations('summary'), $restored->sections[0]['procedure']->getTranslations('summary'));
        $this->assertSame($document->sections[0]['procedure']->adviceItems->count(), $restored->sections[0]['procedure']->adviceItems->count());
        $this->post('/et/clinician/pdf', ['format' => 'a5', 'token' => session('clinician.token')])->assertOk();
    }

    public function test_cookie_sessions_fail_closed(): void
    {
        config(['clinician.enabled' => true, 'session.driver' => 'cookie']);
        $procedure = Procedure::factory()->create();
        $this->actingAs($this->admin())->post('/et/clinician/preview', ['entries' => [['baseSlug' => $procedure->slug]]])->assertRedirect()->assertSessionHas('status', __('clinician.session_unavailable'));
    }

    public function test_generator_failure_is_friendly(): void
    {
        config(['clinician.enabled' => true]);
        $procedure = Procedure::factory()->create();
        $this->mock(ClinicianLeafletGenerator::class)->shouldReceive('generate')->andThrow(new RuntimeException('sensitive'));
        $this->actingAs($this->admin())->from('/et/clinician')->post('/et/clinician/preview', ['entries' => [['baseSlug' => $procedure->slug]]])->assertRedirect('/et/clinician')->assertSessionHas('status', __('clinician.unavailable'));
    }

    public function test_browser_submission_redirects_and_cannot_be_replayed(): void
    {
        config(['clinician.enabled' => true]);
        $procedure = Procedure::factory()->create();
        $this->actingAs($this->admin());
        $input = [
            'submission' => (string) Str::uuid(),
            'entries' => [['baseSlug' => $procedure->slug]],
            'notes' => 'Use short sentences',
            'circumstances' => 'Limited hand mobility',
        ];
        $this->post('/en/clinician/preview', $input)->assertRedirect('/en/clinician/review');
        $this->get('/en/clinician/review')->assertOk()->assertSee(__('clinician.edit_sections', [], 'en'));
        $this->post('/en/clinician/preview', $input)->assertRedirect('/en/clinician')->assertSessionHas('status', __('clinician.duplicate', [], 'en'));
        $this->get('/en/clinician')->assertSee('Use short sentences')->assertSee('Limited hand mobility');
    }

    public function test_saved_edits_replace_the_reviewed_version_and_reach_the_pdf_renderer(): void
    {
        config(['clinician.enabled' => true]);
        $procedure = Procedure::factory()->withContent()->create();
        $this->actingAs($this->admin())->post('/en/clinician/preview', ['entries' => [['baseSlug' => $procedure->slug]]])->assertOk();
        $token = session('clinician.token');
        $this->from('/en/clinician/review')->post('/en/clinician/review', [
            'token' => $token, 'edits' => [['procedure_summary' => 'Use 20 mg.']],
        ])->assertSessionHasErrors('edits');
        $this->post('/en/clinician/review', [
            'token' => $token, 'edits' => [['procedure_summary' => 'Revised recovery summary']],
        ])->assertRedirect('/en/clinician/review');
        $this->get('/en/clinician/review')->assertSee('Revised recovery summary');
        $this->post('/en/clinician/pdf', ['token' => $token, 'format' => 'trifold'])->assertRedirect('/en/clinician');
        $this->mock(RendersPdf::class)->shouldReceive('render')->once()
            ->withArgs(fn ($doc, $print, $categoryProof, $format) => $doc->text($doc->sections[0]['procedure'], 'summary') === 'Revised recovery summary'
                && $format === LeafletFormat::Trifold)
            ->andReturn('%PDF');
        $this->post('/en/clinician/pdf', ['token' => session('clinician.token'), 'format' => 'trifold'])->assertOk();
    }

    public function test_demo_privacy_help_appears_below_both_fields_only_in_demo_mode(): void
    {
        config(['clinician.enabled' => true]);
        $this->actingAs($this->admin());

        foreach (['et', 'en'] as $locale) {
            $helper = __('clinician.demo_data_help', [], $locale);
            $warning = __('clinician.disclaimer', [], $locale);

            config(['app.demo_mode' => true]);
            $this->get("/{$locale}/clinician")->assertOk()
                ->assertDontSee($warning)
                ->assertDontSee('border-amber-300 bg-amber-50')
                ->assertSeeInOrder(['id="circumstances"', 'id="notes"', 'id="demo-data-help"', $helper, 'id="first_name"'], false);

            config(['app.demo_mode' => false]);
            $this->get("/{$locale}/clinician")->assertOk()
                ->assertSee($warning)
                ->assertDontSee($helper);
        }
    }

    public function test_demo_mode_hides_presentation_marks_for_catalogue_and_clinician_leaflets(): void
    {
        config(['app.demo_mode' => true, 'clinician.enabled' => true, 'leaflet.show_draft_marks' => true]);
        $procedure = Procedure::factory()->withContent()->create([
            'summary' => ['et' => 'MUSTAND — Näide: Taastumine', 'en' => 'DRAFT — Example: Recovery'],
        ]);
        $this->actingAs($this->admin());
        foreach (['en' => 'Recovery', 'et' => 'Taastumine'] as $locale => $summary) {
            $this->get("/{$locale}/l/{$procedure->slug}")->assertOk()->assertSee($summary)
                ->assertDontSee(__('wizard.draft', [], $locale));
            $this->post("/{$locale}/clinician/preview", ['entries' => [['baseSlug' => $procedure->slug]]])
                ->assertOk()->assertSee($summary)->assertDontSee(__('wizard.draft', [], $locale))
                ->assertSee(__('app.demo_environment', [], $locale));
        }
        $this->assertSame(ProcedureStatus::Draft, $procedure->fresh()->status);
        config(['app.demo_mode' => false]);
        $this->get("/en/l/{$procedure->slug}")->assertOk()->assertSee('DRAFT — Example: Recovery');
    }
}
