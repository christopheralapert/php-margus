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
use App\Services\Clinician\ClinicianUnavailable;
use App\Services\Clinician\ReviewEdits;
use App\Services\Leaflet\PdfFailureResponse;
use App\Services\Leaflet\RendersPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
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

    public function preview(GenerateLeafletRequest $request, ReviewEdits $editor): View|RedirectResponse
    {
        if (config('session.driver') === 'cookie') {
            return back()->withInput()->with('status', __('clinician.session_unavailable'));
        }

        $submission = $request->validated('submission');
        if ($submission && ! Cache::add('clinician:submission:'.hash('sha256', $request->user()->getAuthIdentifier().':'.$submission), true, max(120, config('clinician.openai.timeout') + 30))) {
            return redirect()->route('clinician.create')->with('status', __('clinician.duplicate'));
        }

        $input = [
            'locale' => app()->getLocale(),
            'entries' => array_map(fn ($entry) => ['baseSlug' => $entry['baseSlug'], 'note' => $entry['note'] ?? null], $request->validated('entries')),
            'circumstances' => $request->validated('circumstances'),
            'notes' => $request->validated('notes'),
            'firstName' => $request->validated('first_name'),
            'date' => $request->procedureDate()?->format('Y-m-d'),
        ];
        try {
            $doc = app(ClinicianLeafletGenerator::class)->generate(new ClinicianInput(...$input));
        } catch (ClinicianUnavailable $exception) {
            return redirect()->route('clinician.create')->withInput()->with('status', __('clinician.'.$exception->reason));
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

        if ($submission) {
            return redirect()->route('clinician.review');
        }

        return view('clinician.preview', ['doc' => $doc, 'token' => $token, 'fields' => $editor->fields($doc)]);
    }

    public function review(Request $request, ReviewEdits $editor): View|RedirectResponse
    {
        $preview = $request->session()->get('clinician');
        if (! is_array($preview) || ($preview['locale'] ?? null) !== app()->getLocale() || ! isset($preview['snapshot'], $preview['token'])) {
            return redirect()->route('clinician.create')->with('status', __('clinician.expired'));
        }

        $doc = ReviewedDocument::restore($preview['snapshot']);

        return view('clinician.preview', ['doc' => $doc, 'token' => $preview['token'], 'fields' => $editor->fields($doc)]);
    }

    public function update(Request $request, ReviewEdits $editor): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'size:40'],
            'edits' => ['required', 'array', 'max:5'],
            'edits.*' => ['array', 'max:120'],
            'edits.*.*' => ['nullable', 'string', 'max:1000'],
        ]);
        $preview = $request->session()->get('clinician');
        if (! $this->matchesPreview($preview, $validated['token'])) {
            return redirect()->route('clinician.create')->with('status', __('clinician.expired'));
        }

        $doc = ReviewedDocument::restore($preview['snapshot']);
        $editor->apply($doc, $validated['edits']);
        $request->session()->put('clinician.snapshot', ReviewedDocument::capture($doc));
        $request->session()->put('clinician.token', Str::random(40));

        return redirect()->route('clinician.review')->with('status', __('clinician.edits_saved'));
    }

    public function pdf(GenerateLeafletRequest $request, RendersPdf $renderer): Response|RedirectResponse|StreamedResponse
    {
        $input = $request->session()->get('clinician');
        if (! $this->matchesPreview($input, $request->validated('token'))) {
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

    private function matchesPreview(mixed $preview, string $token): bool
    {
        return is_array($preview)
            && ($preview['locale'] ?? null) === app()->getLocale()
            && is_array($preview['snapshot'] ?? null)
            && is_string($preview['token'] ?? null)
            && hash_equals($preview['token'], $token);
    }
}
