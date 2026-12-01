<?php

namespace Tests\Feature\Clinician;

use App\Console\ClinicianSamples;
use App\Enums\AdviceSection;
use App\Enums\LeafletFormat;
use App\Enums\TimelinePhase;
use App\Models\AdviceItem;
use App\Services\Clinician\ClinicianSafety;
use App\Services\Leaflet\LeafletDocument;
use App\Services\Leaflet\PdfAdvice;
use App\Services\Leaflet\PdfRenderer;
use App\Services\Leaflet\QrCodeFactory;
use App\Support\Settings;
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
            'e-combined' => [5, '36'],
            'f-frenectomy' => [4, null],
            'g-sinus-implant' => [5, '26'],
            'h-six-procedures' => [['et' => 9, 'en' => 8], '38'],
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
                $this->assertLessThanOrEqual(is_array($maxA5) ? $maxA5[$doc->locale] : $maxA5, $pages, $name);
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
            $this->assertGreaterThanOrEqual(str_starts_with($name, 'h-') ? 1 : 3, count($doc->clinicianInstructions), $name);
            foreach ($doc->clinicianInstructions as $instruction) {
                $this->assertStringContainsString($this->normalize($instruction['text']), $front, $name);
            }
            $titles = array_map(fn (array $section): string => $doc->text($section['procedure'], 'name'), $doc->sections);
            if (count($titles) > 2) {
                $this->assertStringContainsString(__('pdf.multi_procedure_title', ['count' => count($titles)], $doc->locale), $front, $name);
                $cover[0] = '-raw';
                $rawCover = $this->compact($this->extract($pdf, $cover));
                foreach ($titles as $title) {
                    $this->assertStringContainsString($this->compact($title), $rawCover, $name);
                }
            } else {
                $this->assertStringContainsString(implode(' ', $titles), $front, $name);
            }
            if ($tooth !== null) {
                $this->assertStringContainsString(($doc->locale === 'et' ? 'hammas ' : 'tooth ').$tooth, $front, $name);
            }
            if (str_starts_with($name, 'h-')) {
                $this->assertStringContainsString('test', $front, $name);
                $this->assertStringContainsString($doc->formattedDate(), $front, $name);
                $this->assertClinicQr($doc, $pdf, $format, $pages);
            }
            $this->assertStringContainsString($doc->locale === 'et' ? 'Lumi Kliinik' : 'Lumi Clinic', $all, $name);
            $this->assertStringContainsString($t('pdf.recovery_timeline'), $all, $name);
            $this->assertStringContainsString(mb_strtoupper($t('pdf.red_flags')), $this->normalize($all), $name);
            // A synthetic .example clinic email is printed as contact information.
            $this->assertDoesNotMatchRegularExpression('/(?<![.\p{L}])(?:draft|sample|example|mustand|näide|näidis)(?!\p{L})/iu', $all, $name);
            $raw = $this->extract($pdf, ['-raw']);
            $compact = $this->compact($raw);
            $medication = app(ClinicianSafety::class)->requiredAdvice()['pain'][0][$doc->locale];
            $this->assertSame($format === LeafletFormat::Trifold ? 1 : count($titles), substr_count($compact, $this->compact($medication)), $name);
            $this->assertStringNotContainsString($this->compact($t('clinician_samples.frenectomy.pain_paraphrase')), $compact, $name);
            foreach (TimelinePhase::cases() as $phase) {
                $label = $format === LeafletFormat::A5 ? mb_strtoupper($phase->pdfLabel($doc->locale)) : $phase->pdfLabel($doc->locale);
                $this->assertSame(count($titles), substr_count($compact, $this->compact($label)), "$name $label");
            }
            $this->assertNotEmpty($doc->reviewFlags);
            foreach ($doc->reviewFlags as $flag) {
                $this->assertStringNotContainsString($this->compact($flag), $compact, $name);
            }
            if ($format === LeafletFormat::A5) {
                foreach ($doc->sections as ['procedure' => $procedure]) {
                    foreach ($procedure->timelineSteps as $step) {
                        $this->assertStringContainsString($this->compact($doc->text($step, 'body')), $compact, $name);
                    }
                }
            } else {
                if (str_starts_with($name, 'h-')) {
                    $this->assertStringNotContainsString('…', $raw, $name);
                    $this->assertStringNotContainsString('...', $raw, $name);
                    $iudShort = $doc->locale === 'et' ? 'Võib esineda kergeid krampe ja määrimist.' : 'Mild cramps and spotting may occur.';
                    $this->assertStringContainsString($this->compact($iudShort), $compact, $name);
                    foreach ($doc->sections as ['procedure' => $procedure]) {
                        $summaryShort = $doc->text($procedure, 'summary_short', useFallbackLocale: false);
                        $this->assertNotEmpty($summaryShort, $name);
                        $this->assertStringContainsString($this->compact($summaryShort), $compact, $name);
                        foreach ($procedure->timelineSteps as $step) {
                            $short = $doc->text($step, 'short');
                            $this->assertNotEmpty($short, $name);
                            $this->assertStringContainsString($this->compact($step->phase->pdfLabel($doc->locale).' · '.$short), $compact, $name);
                        }
                    }
                }
            }
            $pageText = explode("\f", rtrim($raw, "\r\n\f"));
            $this->assertCount($pages, $pageText, $name);
            $disclaimer = app(Settings::class)->localized('leaflet.disclaimer', $doc->locale);
            $footer = app(Settings::class)->localized('clinic.name', $doc->locale).'·'.app(Settings::class)->get('clinic.phone');
            foreach (array_slice($pageText, 0, $format === LeafletFormat::A5 ? -1 : null) as $index => $page) {
                $body = str_replace($this->compact($disclaimer.$footer.($index + 1).'/'.$pages), '', $this->compact($page));
                $this->assertGreaterThanOrEqual(120, mb_strlen($body), "$name page ".($index + 1));
            }
            $warnings = array_values(array_filter($pageText, fn (string $page): bool => str_contains($this->compact($page), $this->compact(mb_strtoupper($t('pdf.red_flags'))))));
            $this->assertCount(1, $warnings, $name);
            $warningPage = $this->compact($format === LeafletFormat::Trifold
                ? $this->extract($pdf, ['-raw', '-f', '1', '-l', '1', '-x', '0', '-y', '0', '-W', '283', '-H', '596'])
                : $warnings[0]);
            $this->assertStringContainsString($this->compact($t('pdf.call_clinic')), $warningPage, $name);
            $this->assertStringContainsString($this->compact($t('pdf.emergency')), $warningPage, $name);
            // The required emergency warning and the separate call box both display 112.
            $this->assertSame(2, substr_count($warningPage, '112'), $name);
            foreach (app(PdfAdvice::class)->redFlags($doc) as $flag) {
                $this->assertStringContainsString($this->compact($doc->text($flag['item'], 'text')), $warningPage, $name);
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

    public function test_overflowing_trifold_keeps_verbatim_instructions_and_distinct_warnings_with_the_same_key(): void
    {
        $this->seed();
        $sample = collect(app(ClinicianSamples::class)->documents())->get('h-six-procedures-en');
        $procedure = $sample->sections[0]['procedure'];
        $procedure->forgetTranslation('summary_short', 'en');
        $procedure->setTranslation('summary', 'en', 'The jaw may be stiff. This belongs in the full procedure summary.');
        $step = $procedure->timelineSteps->first();
        $step->forgetTranslation('short', 'en');
        $step->setTranslation('body', 'en', 'Rest your jaw today. This second sentence belongs in the full guide.');
        $instructions = array_map(fn (int $entry): array => [
            'label' => $sample->text($sample->sections[$entry - 1]['procedure'], 'name'),
            'text' => trim(str_repeat("Synthetic instruction for entry $entry. ", 8))." End of entry $entry.",
        ], range(1, 6));
        $warnings = array_map(fn (int $entry): string => trim(str_repeat("Synthetic warning for entry $entry. ", 24))." End of warning $entry.", range(1, 6));
        $activity = ['Avoid strenuous exercise for the first few days.', 'For the first few days, avoid strenuous exercise.'];
        foreach ($sample->sections as $index => ['procedure' => $procedure]) {
            if (isset($activity[$index])) {
                $procedure->adviceItems->push(AdviceItem::factory()->make([
                    'section' => AdviceSection::Activity,
                    'text' => ['en' => $activity[$index]],
                    'merge_key' => null,
                ]));
            }
            $procedure->adviceItems->push(AdviceItem::factory()->make([
                'section' => AdviceSection::RedFlag,
                'text' => ['en' => $warnings[$index]],
                'merge_key' => 'general.synthetic_warning',
            ]));
        }
        $doc = new LeafletDocument('en', $sample->firstName, $sample->date, $sample->sections, personalized: true, clinicianInstructions: $instructions);
        $renderer = app(PdfRenderer::class);
        $pdf = $renderer->render($doc, format: LeafletFormat::Trifold);
        $this->assertSame(2, $renderer->createMpdf()->setSourceFile(StreamReader::createByString($pdf)));
        $inside = $this->compact($this->extract($pdf, ['-raw', '-f', '2', '-l', '2']));
        $this->assertStringContainsString($this->compact($step->phase->pdfLabel('en').' · Rest your jaw today.'), $inside);
        $this->assertStringNotContainsString($this->compact('This second sentence'), $inside);
        $this->assertStringContainsString($this->compact('The jaw may be stiff.'), $inside);
        $this->assertStringNotContainsString($this->compact('This belongs in the full procedure summary.'), $inside);
        $this->assertStringContainsString($this->compact($activity[0]), $inside);
        $this->assertStringNotContainsString($this->compact($activity[1]), $inside);
        $outside = $this->compact($this->extract($pdf, ['-raw', '-f', '1', '-l', '1']));
        foreach ([...$warnings, ...array_column($instructions, 'text')] as $text) {
            $this->assertStringContainsString($this->compact($text), $outside);
        }
        $warningPanel = $this->compact($this->extract($pdf, ['-raw', '-f', '1', '-l', '1', '-x', '0', '-y', '0', '-W', '283', '-H', '596']));
        $this->assertStringContainsString('EMERGENCY', $warningPanel);
        $this->assertSame(2, substr_count($warningPanel, '112'));
    }

    private function assertClinicQr(LeafletDocument $doc, string $pdf, LeafletFormat $format, int $pages): void
    {
        $url = route('home', ['locale' => $doc->locale]);
        $this->assertStringNotContainsString($doc->firstName, $url);
        $this->assertStringNotContainsString($doc->date->format('Y-m-d'), $url);
        $this->assertStringNotContainsString('?', $url);
        foreach ($doc->sections as ['procedure' => $procedure]) {
            $this->assertStringNotContainsString($procedure->slug, $url);
        }
        $uri = app(QrCodeFactory::class)->dataUri($url, quietZone: true);
        $settings = app(Settings::class);
        $html = $format === LeafletFormat::A5
            ? view('pdf.a5.back', compact('doc', 'settings') + ['printMode' => false])->render()
            : view('pdf.trifold.panel', compact('doc', 'settings') + ['kind' => 'back', 'blocks' => [], 'truncated' => false, 'followUps' => []])->render();
        $this->assertStringContainsString('src="'.$uri.'"', $html);
        $contactPage = (string) ($format === LeafletFormat::A5 ? $pages : 1);
        $text = $this->extract($pdf, ['-raw', '-f', $contactPage, '-l', $contactPage]);
        $this->assertStringContainsString($this->compact(__('pdf.clinician_qr_caption', [], $doc->locale)), $this->compact($text));
        [$width, $height] = getimagesizefromstring(base64_decode(substr($uri, strlen('data:image/png;base64,'))));
        $images = new Process(['pdfimages', '-f', $contactPage, '-l', $contactPage, '-list', '-']);
        $images->setInput($pdf)->mustRun();
        $this->assertSame(1, preg_match("/^\s*{$contactPage}\s+\d+\s+image\s+{$width}\s+{$height}\s+\S+\s+\d+\s+\d+\s+\S+\s+\S+\s+\d+\s+\d+\s+(\d+)/m", $images->getOutput(), $matches));
        $size = $width * 25.4 / (int) $matches[1];
        $this->assertGreaterThanOrEqual(26, $size);
        $this->assertLessThanOrEqual(32, $size);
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

    private function compact(string $text): string
    {
        return preg_replace('/[\s\p{Cf}]+/u', '', $text);
    }
}
