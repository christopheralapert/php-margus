<?php

namespace App\Console\Commands;

use App\Console\ClinicianSamples;
use App\Enums\LeafletFormat;
use App\Http\Controllers\Clinician\ReviewedDocument;
use App\Services\Leaflet\PdfRenderer;
use App\Services\Leaflet\SharedLeafletLink;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

final class RenderClinicianSamples extends Command
{
    protected $signature = 'clinician:render-samples';

    public function getDescription(): string
    {
        return __('clinician_samples.description');
    }

    public function handle(ClinicianSamples $samples): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error(__('clinician_samples.local_only'));

            return self::FAILURE;
        }

        $connection = DB::getDefaultConnection();
        $previousSampleConnection = config('database.connections.clinician_samples');
        $previousSettings = app(Settings::class);
        $output = storage_path('app/clinician-samples');
        try {
            config(['database.connections.clinician_samples' => [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
            ]]);
            DB::purge('clinician_samples');
            DB::setDefaultConnection('clinician_samples');
            $settings = new Settings(Cache::store('array'));
            app()->instance(Settings::class, $settings);
            $settings->flush();

            if ($this->callSilent('migrate', ['--database' => 'clinician_samples', '--force' => true]) !== self::SUCCESS
                || $this->callSilent('db:seed', ['--database' => 'clinician_samples', '--class' => DatabaseSeeder::class, '--force' => true]) !== self::SUCCESS) {
                return self::FAILURE;
            }

            File::ensureDirectoryExists($output);
            $renderer = app(PdfRenderer::class);
            foreach ($samples->documents() as $name => $doc) {
                // A fixed synthetic link exercises the printed caption and QR layout.
                $share = SharedLeafletLink::forToken($doc->locale, '_'.str_repeat('x', 42), CarbonImmutable::parse('2026-12-24'));
                $doc = ReviewedDocument::restore(ReviewedDocument::capture($doc), $share);
                foreach (LeafletFormat::cases() as $format) {
                    $path = "$output/$name-{$format->value}.pdf";
                    File::replace($path, $renderer->render($doc, format: $format));
                    $this->line($path);
                }
            }

            return self::SUCCESS;
        } finally {
            DB::purge('clinician_samples');
            DB::setDefaultConnection($connection);
            config(['database.connections.clinician_samples' => $previousSampleConnection]);
            app(Settings::class)->flush();
            app()->instance(Settings::class, $previousSettings);
        }
    }
}
