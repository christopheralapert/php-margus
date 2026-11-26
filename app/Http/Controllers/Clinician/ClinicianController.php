<?php

namespace App\Http\Controllers\Clinician;

use App\Enums\ConsentPurpose;
use App\Enums\LeafletFormat;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinician\GenerateLeafletRequest;
use App\Models\Consent;
use App\Models\Procedure;
use App\Services\Clinician\ClinicianInput;
use App\Services\Clinician\ClinicianLeafletGenerator;
use App\Services\Leaflet\PdfFailureResponse;
use App\Services\Leaflet\RendersPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ClinicianController extends Controller
{
    public function __construct(private readonly PdfFailureResponse $pdfFailure)
    {
        abort_unless(config('clinician.enabled'), 404);
    }

    public function create(): View
    {
        $procedures = Procedure::query()->active()->orderBy('sort')->orderBy('id')->get();
        $common = $procedures->whereIn('slug', config('clinician.common_procedures', []));
        $other = $procedures->whereNotIn('slug', $common->pluck('slug'));

        return view('clinician.create', compact('common', 'other'));
    }

    public function preview(GenerateLeafletRequest $request): View|RedirectResponse
    {
        if (config('session.driver') === 'cookie') {
            return back()->withInput()->with('status', __('clinician.session_unavailable'));
        }

        $input = [
            'locale' => app()->getLocale(),
            'entries' => array_map(fn ($entry) => ['baseSlug' => $entry['baseSlug'], 'note' => $entry['note'] ?? null], $request->validated('entries')),
            'notes' => $request->validated('notes'),
            'firstName' => $request->validated('first_name'),
            'date' => $request->procedureDate()?->format('Y-m-d'),
        ];
        try {
            $doc = app(ClinicianLeafletGenerator::class)->generate(new ClinicianInput(...$input));
        } catch (Throwable) {
            return back()->withInput()->with('status', __('clinician.unavailable'));
        }

        if ($input['firstName'] !== null || $input['date'] !== null) {
            Consent::create([
                'purpose' => ConsentPurpose::PersonalisedLeaflet,
                'user_id' => $request->user()?->id,
                'text_version' => config('leaflet.consent_version'),
                'locale' => app()->getLocale(),
                'given_at' => now(),
            ]);
        }

        $token = Str::random(40);
        $request->session()->put('clinician', $input + ['snapshot' => ReviewedDocument::capture($doc), 'token' => $token]);

        return view('clinician.preview', compact('doc', 'token'));
    }

    public function pdf(GenerateLeafletRequest $request, RendersPdf $renderer): Response|RedirectResponse|StreamedResponse
    {
        $input = $request->session()->get('clinician');
        if (! is_array($input) || ($input['locale'] ?? null) !== app()->getLocale() || ! is_string($input['token'] ?? null) || ! hash_equals($input['token'], $request->validated('token')) || ! is_array($input['snapshot'] ?? null)) {
            return redirect()->route('clinician.create')->with('status', __('clinician.expired'));
        }

        try {
            $doc = ReviewedDocument::restore($input['snapshot']);
        } catch (Throwable) {
            return redirect()->route('clinician.create')->with('status', __('clinician.unavailable'));
        }

        $format = LeafletFormat::from($request->validated('format'));
        $response = $this->pdfFailure->download($renderer, $doc, $format, $format->filename($doc->locale), stream: true);
        if ($response->isSuccessful()) {
            $request->session()->forget('clinician');
        }

        return $response;
    }
}
