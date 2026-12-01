<?php

namespace Tests\Feature\Clinician;

use App\Console\ClinicianSamples;
use App\Enums\LeafletFormat;
use App\Services\Clinician\ClinicianSafety;
use App\Services\Leaflet\PdfRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use setasign\Fpdi\PdfParser\StreamReader;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PdfSamplesTest extends TestCase
{
    use RefreshDatabase;

    public static function formats(): array
    {
        return [
            'A5' => [LeafletFormat::A5],
            'trifold' => [LeafletFormat::Trifold],
        ];
    }

    #[DataProvider('formats')]
    public function test_demo_pdfs_render_the_bilingual_clinician_matrix(LeafletFormat $format): void
    {
        $this->seed();
        Http::preventStrayRequests();
        config(['app.demo_mode' => true, 'leaflet.show_draft_marks' => false, 'leaflet.draft_watermark' => true]);
        $renderer = app(PdfRenderer::class);
        $cases = [
            'a-extraction' => [4, null],
            'b-wisdom' => [4, '38'],
            'c-implant' => [4, '36'],
            'd-root-canal' => [4, '46'],
            'e-combined' => [6, '36'],
            'f-frenectomy' => [4, null],
            'g-sinus-implant' => [5, '26'],
        ];
        $rendered = [];
        foreach (app(ClinicianSamples::class)->documents() as $name => $doc) {
            $rendered[] = $name;
            [$maxA5, $tooth] = $cases[substr($name, 0, -3)];
            $pdf = $renderer->render($doc, format: $format);
            $pages = $renderer->createMpdf()->setSourceFile(StreamReader::createByString($pdf));
            if ($format === LeafletFormat::Trifold) {
                $this->assertSame(2, $pages, $name);
            } else {
                $this->assertGreaterThanOrEqual(4, $pages, $name);
                $this->assertLessThanOrEqual($maxA5, $pages, $name);
            }

            $this->assertTrue($doc->hasDraft());
            $this->assertFalse($doc->showDraftMarks());
            $cover = ['-layout', '-f', '1', '-l', '1'];
            if ($format === LeafletFormat::Trifold) {
                // At the default 72 DPI the front panel starts at 200 mm.
                array_push($cover, '-x', '567', '-y', '0', '-W', '275', '-H', '596');
            }
            $front = $this->normalize($this->extract($pdf, $cover));
            $all = $this->extract($pdf, ['-layout']);
            $t = fn (string $key): string => __($key, [], $doc->locale);
            $this->assertStringContainsString($t('clinician.pdf.heading'), $front, $name);
            $this->assertGreaterThanOrEqual(3, count($doc->clinicianInstructions), $name);
            foreach ($doc->clinicianInstructions as $instruction) {
                $this->assertStringContainsString($this->normalize($instruction['text']), $front, $name);
            }
            $titles = array_map(fn (array $section): string => $doc->text($section['procedure'], 'name'), $doc->sections);
            $title = implode(' ', $titles);
            if ($tooth !== null) {
                $title .= count($titles) === 1 ? ' · ' : ' ';
                $title .= ($doc->locale === 'et' ? 'hammas ' : 'tooth ').$tooth;
            }
            $this->assertStringContainsString($title, $front, $name);
            $this->assertStringContainsString($doc->locale === 'et' ? 'Lumi Kliinik' : 'Lumi Clinic', $all, $name);
            $this->assertStringContainsString($t('pdf.recovery_timeline'), $all, $name);
            $this->assertStringContainsString(mb_strtoupper($t('pdf.red_flags')), $this->normalize($all), $name);
            // A synthetic .example clinic email is printed as contact information.
            $this->assertDoesNotMatchRegularExpression('/(?<![.\p{L}])(?:draft|sample|example|mustand|näide|näidis)(?!\p{L})/iu', $all, $name);
            $raw = $this->extract($pdf, ['-raw']);
            $compact = preg_replace('/\s+/u', '', $raw);
            if ($format === LeafletFormat::Trifold) {
                $medication = app(ClinicianSafety::class)->requiredAdvice()['pain'][0][$doc->locale];
                $this->assertSame(1, substr_count($compact, preg_replace('/\s+/u', '', $medication)), $name);
            }
            $this->assertNotEmpty($doc->reviewFlags);
            foreach ($doc->reviewFlags as $flag) {
                $this->assertStringNotContainsString(preg_replace('/\s+/u', '', $flag), $compact, $name);
            }
            foreach ($doc->sections as ['procedure' => $procedure]) {
                foreach ($procedure->timelineSteps as $step) {
                    $this->assertStringContainsString(preg_replace('/\s+/u', '', $doc->text($step, 'body')), $compact, $name);
                }
            }
            $pageText = explode("\f", rtrim($raw, "\r\n\f"));
            $this->assertCount($pages, $pageText, $name);
            foreach ($pageText as $page) {
                $this->assertNotSame('', trim($page), $name);
            }
        }

        $this->assertSame(array_merge(...array_map(fn (string $case): array => ["$case-et", "$case-en"], array_keys($cases))), $rendered);
    }

    public function test_sample_command_is_guarded_outside_local_and_testing(): void
    {
        $this->app->instance('env', 'production');
        $this->artisan('clinician:render-samples')
            ->expectsOutput(__('clinician_samples.local_only'))
            ->assertFailed();
    }

    private function extract(string $pdf, array $options): string
    {
        $process = new Process(['pdftotext', ...$options, '-', '-']);

        return $process->setInput($pdf)->mustRun()->getOutput();
    }

    private function normalize(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }
}
