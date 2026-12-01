<?php

namespace Tests\Feature\Clinician;

use App\Enums\LeafletFormat;
use App\Models\Procedure;
use App\Models\SharedLeaflet;
use App\Models\User;
use App\Services\Leaflet\LeafletDocument;
use App\Services\Leaflet\QrCodeFactory;
use App\Services\Leaflet\RendersPdf;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SharedLeafletTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clinician.enabled' => true, 'clinician.provider' => 'fake', 'clinician.share_days' => 30]);
        Http::preventStrayRequests();
        $this->travelTo(now()->setDate(2026, 12, 2)->startOfDay());
    }

    public function test_approval_reuses_one_encrypted_share_and_a_guest_can_read_it(): void
    {
        $this->preview();
        $this->assertDatabaseCount('shared_leaflets', 0);
        $this->approve();
        $token = $this->shareToken();
        $share = SharedLeaflet::sole();
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $token);
        $this->assertSame(hash('sha256', $token), $share->token_hash);
        $this->assertNotSame($token, session('clinician.share.token'));
        $this->assertSame('en', $share->locale);
        $this->assertSame('01.01.2027', $share->expires_at->format('d.m.Y'));
        $this->assertSame(['clinicianInstructions', 'sections'], array_keys($share->content));
        $json = json_encode($share->content, JSON_THROW_ON_ERROR);
        foreach (['Syntheticname', '2026-09-11', 'reviewFlags', 'user_id', 'Synthetic reviewer', 'reviewed_by', $token] as $private) {
            $this->assertStringNotContainsString($private, $json);
            $this->assertStringNotContainsString($private, $share->getRawOriginal('content'));
        }
        $this->assertStringContainsString('Keep this synthetic instruction.', $json);
        $this->assertStringNotContainsString('Keep this synthetic instruction.', $share->getRawOriginal('content'));

        $this->approve();
        $this->assertSame($token, $this->shareToken());
        $this->assertSame($share->id, SharedLeaflet::sole()->id);
        auth()->logout();

        $response = $this->get("/en/l/$token")->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee(['Valid until 01.01.2027', 'Synthetic recovery summary.', 'Keep this synthetic instruction.', 'tel:112'])
            ->assertDontSee(['Syntheticname', '11 Sep 2026', $token, __('clinician.edit_sections'), __('clinician.approve')]);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertNotSame("/en/l/$token", parse_url(session()->previousUrl() ?? '', PHP_URL_PATH));
        $this->get("/et/l/$token")->assertNotFound()->assertSee(__('errors.404.title', [], 'et'));
    }

    public function test_edit_keeps_the_approved_link_until_reapproval_rotates_it(): void
    {
        $this->preview();
        $this->approve();
        $old = $this->shareToken();
        $this->post('/en/clinician/review', [
            'token' => session('clinician.token'),
            'edits' => [['procedure_summary' => 'Revised synthetic recovery summary.']],
        ])->assertRedirect('/en/clinician/review')->assertSessionMissing('clinician.approved_hash');

        $this->get("/en/l/$old")->assertOk()->assertSee('Synthetic recovery summary.')->assertDontSee('Revised synthetic recovery summary.');
        $this->approve();
        $new = $this->shareToken();
        $this->assertNotSame($old, $new);
        $this->assertSame(hash('sha256', $new), SharedLeaflet::sole()->token_hash);
        $this->get("/en/l/$old")->assertNotFound()->assertSee(__('errors.404.title', [], 'en'));
        $this->get("/en/l/$new")->assertOk()->assertSee('Revised synthetic recovery summary.');
    }

    public function test_unknown_and_expired_links_have_the_same_404_and_pruning_keeps_live_rows(): void
    {
        $this->preview();
        $this->approve();
        $expired = $this->shareToken();
        $expiredId = SharedLeaflet::sole()->id;
        $this->travel(30)->days();
        $this->post('/en/clinician/pdf', ['token' => session('clinician.token'), 'format' => 'a5'])
            ->assertRedirect('/en/clinician/review')->assertSessionHas('status', __('clinician.approve_first'));
        $this->get('/en/clinician/review')->assertViewHas('approved', false);
        $this->preview();
        $this->approve();
        $live = $this->shareToken();

        foreach ([$expired, '_'.str_repeat('x', 42)] as $token) {
            $this->get("/en/l/$token")->assertNotFound()
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee(__('errors.404.title', [], 'en'))
                ->assertDontSee([$token, 'Synthetic recovery summary.']);
        }
        $this->artisan('clinician:prune-shared')->assertSuccessful();
        $this->assertDatabaseMissing('shared_leaflets', ['id' => $expiredId]);
        $this->assertSame(hash('sha256', $live), SharedLeaflet::sole()->token_hash);
        $this->get("/en/l/$live")->assertOk();
    }

    #[DataProvider('sharingModes')]
    public function test_both_pdf_templates_encode_the_expected_qr_target(bool $enabled): void
    {
        config(['clinician.share_days' => $enabled ? 30 : 0, 'app.url' => 'https://leaflet.example.test']);
        $this->preview();
        $this->approve();
        $this->assertDatabaseCount('shared_leaflets', $enabled ? 1 : 0);
        $expectedUrl = $enabled
            ? 'https://leaflet.example.test/en/l/'.$this->shareToken()
            : route('home', ['locale' => 'en']);
        $caption = $enabled
            ? 'Scan: these recommendations online (valid until 01.01.2027)'
            : __('pdf.clinician_qr_caption', [], 'en');
        $expectedQr = app(QrCodeFactory::class)->dataUri($expectedUrl, quietZone: true);

        $this->mock(RendersPdf::class)->shouldReceive('render')->twice()
            ->andReturnUsing(function (LeafletDocument $doc, bool $print, bool $categoryProof, LeafletFormat $format) use ($caption, $expectedQr): string {
                $settings = app(Settings::class);
                $html = $format === LeafletFormat::A5
                    ? view('pdf.a5.back', compact('doc', 'settings') + ['printMode' => false])->render()
                    : view('pdf.trifold.panel', compact('doc', 'settings') + ['kind' => 'back', 'blocks' => [], 'truncated' => false, 'followUps' => []])->render();

                $this->assertStringContainsString('src="'.$expectedQr.'"', $html);
                $this->assertStringContainsString($caption, $html);

                return '%PDF';
            });

        foreach (LeafletFormat::cases() as $format) {
            $this->post('/en/clinician/pdf', ['token' => session('clinician.token'), 'format' => $format->value])->assertOk();
        }
    }

    public static function sharingModes(): array
    {
        return ['shared recommendations' => [true], 'clinic home' => [false]];
    }

    private function preview(): void
    {
        $procedure = Procedure::factory()->withContent()->create([
            'summary' => ['en' => 'Synthetic recovery summary.'],
            'reviewed_by' => 'Synthetic reviewer',
        ]);
        $this->actingAs(User::factory()->create(['is_admin' => true]))->post('/en/clinician/preview', [
            'entries' => [['slug' => $procedure->slug]],
            'first_name' => 'Syntheticname',
            'date' => '11/09/2026',
            'consent' => '1',
            'notes' => 'Keep this synthetic instruction.',
        ])->assertOk();
    }

    private function approve(): void
    {
        $this->post('/en/clinician/approve', ['token' => session('clinician.token')])->assertRedirect('/en/clinician/review');
    }

    private function shareToken(): string
    {
        return Crypt::decryptString(session('clinician.share.token'));
    }
}
