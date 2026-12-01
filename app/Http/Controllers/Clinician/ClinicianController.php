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
use App\Services\Clinician\DentalDetails;
use App\Services\Clinician\GenerationTimeout;
use App\Services\Clinician\LeafletSharing;
use App\Services\Clinician\ProcedureEntry;
use App\Services\Clinician\ReviewEdits;
use App\Services\Leaflet\PdfFailureResponse;
use App\Services\Leaflet\RendersPdf;
use Illuminate\Http\JsonResponse;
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
    public function __construct(
        private readonly PdfFailureResponse $pdfFailure,
        private readonly LeafletSharing $sharing,
    ) {
        abort_unless(config('clinician.enabled'), 404);
    }

    public function create(): View
    {
        $procedures = Procedure::query()->active()->orderBy('sort')->orderBy('id')->get();
        $common = $procedures->whereIn('slug', config('clinician.common_procedures', []));
        $other = $procedures->whereNotIn('slug', $common->pluck('slug'));

        return view('clinician.create', compact('common', 'other'));
    }

    public function procedures(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:120']]);
        $query = Str::lower($validated['q'] ?? '');
        $locale = app()->getLocale();
        $results = Procedure::query()->active()->with('category')->orderBy('sort')->orderBy('id')->lazy()
            ->filter(fn (Procedure $procedure) => $query === '' || Str::contains(
                Str::lower($procedure->getTranslation('name', $locale, false).' '.$procedure->getTranslation('search_keywords', $locale, false)),
                $query,
            ))
            ->take(10)->values()->map(fn (Procedure $procedure) => [
                'slug' => $procedure->slug,
                'name' => $procedure->getTranslation('name', $locale),
                'category' => $procedure->category->getTranslation('name', $locale),
            ])->all();

        return response()->json($results);
    }

    public function preview(GenerateLeafletRequest $request, ReviewEdits $editor): View|RedirectResponse
    {
        if (config('session.driver') === 'cookie') {
            return back()->withInput()->with('status', __('clinician.session_unavailable'));
        }

        $submission = $request->validated('submission');
        $entries = $request->procedureEntries();
        if ($submission && ! Cache::add('clinician:submission:'.hash('sha256', $request->user()->getAuthIdentifier().':'.$submission), true, GenerationTimeout::execution())) {
            return redirect()->route('clinician.create')->with('status', __('clinician.duplicate'));
        }

        $request->session()->forget('clinician.approved_hash');
        $dental = $request->validated('dental') ?? [];
        $input = new ClinicianInput(
            locale: app()->getLocale(),
            entries: array_map(fn (array $entry) => new ProcedureEntry($entry['slug'] ?? null, $entry['name'] ?? null, $entry['note'] ?? null), $entries),
            circumstances: $request->validated('circumstances'),
            notes: $request->validated('notes'),
            firstName: $request->validated('first_name'),
            date: $request->procedureDate()?->format('Y-m-d'),
            dental: DentalDetails::fromArray($dental),
        );
        try {
            $doc = app(ClinicianLeafletGenerator::class)->generate($input);
        } catch (ClinicianUnavailable $exception) {
            return redirect()->route('clinician.create')->withInput()->with('status', __('clinician.'.$exception->reason));
        } catch (Throwable) {
            return redirect()->route('clinician.create')->withInput()->with('status', __('clinician.unavailable'));
        }

        if ($input->firstName !== null || $input->date !== null) {
            Consent::create([
                'purpose' => ConsentPurpose::PersonalisedLeaflet,
                'user_id' => $request->user()?->id,
                'text_version' => config('leaflet.consent_version'),
                'locale' => app()->getLocale(),
                'given_at' => now(),
            ]);
        }

        $token = Str::random(40);
        $request->session()->put('clinician', [
            'locale' => app()->getLocale(),
            'entries' => $entries,
            'dental' => $dental,
            'circumstances' => $input->circumstances,
            'notes' => $input->notes,
            'firstName' => $input->firstName,
            'date' => $input->date,
            'snapshot' => ReviewedDocument::capture($doc),
            'token' => $token,
        ]);

        if ($submission) {
            return redirect()->route('clinician.review');
        }

        return view('clinician.preview', ['doc' => $doc, 'token' => $token, 'fields' => $editor->fields($doc), 'approved' => false]);
    }

    public function review(Request $request, ReviewEdits $editor): View|RedirectResponse
    {
        $preview = $request->session()->get('clinician');
        if (! is_array($preview) || ($preview['locale'] ?? null) !== app()->getLocale() || ! isset($preview['snapshot'], $preview['token'])) {
            return redirect()->route('clinician.create')->with('status', __('clinician.expired'));
        }

        $doc = ReviewedDocument::restore($preview['snapshot']);
        $approved = $this->isApproved($preview)
            && (config('clinician.share_days') <= 0
                || $this->sharing->link($preview['share'] ?? null, $preview['locale'], $preview['approved_hash']) !== null);

        return view('clinician.preview', ['doc' => $doc, 'token' => $preview['token'], 'fields' => $editor->fields($doc), 'approved' => $approved]);
    }

    public function update(Request $request, ReviewEdits $editor): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'size:40'],
            'edits' => ['required', 'array', 'max:7'],
            'edits.*' => ['array', 'max:120'],
            'edits.*.*' => ['nullable', 'string', 'max:1000'],
        ]);
        $preview = $request->session()->get('clinician');
        if (! $this->matchesPreview($preview, $validated['token'])) {
            return redirect()->route('clinician.create')->with('status', __('clinician.expired'));
        }

        $doc = ReviewedDocument::restore($preview['snapshot']);
        $instructions = $editor->apply($doc, $validated['edits']);
        $snapshot = ReviewedDocument::capture($doc);
        $snapshot['clinicianInstructions'] = $instructions;
        $request->session()->put('clinician.snapshot', $snapshot);
        $request->session()->put('clinician.token', Str::random(40));
        $request->session()->forget('clinician.approved_hash');

        return redirect()->route('clinician.review')->with('status', __('clinician.edits_saved'));
    }

    public function approve(Request $request): RedirectResponse
    {
        $validated = $request->validate(['token' => ['required', 'string', 'size:40']]);
        $preview = $request->session()->get('clinician');
        if (! $this->matchesPreview($preview, $validated['token'])) {
            return redirect()->route('clinician.create')->with('status', __('clinician.expired'));
        }

        $snapshotHash = ReviewedDocument::hash($preview['snapshot']);
        $request->session()->put([
            'clinician.share' => $this->sharing->approve($preview['snapshot'], $snapshotHash, $preview['share'] ?? null),
            'clinician.approved_hash' => $snapshotHash,
        ]);

        return redirect()->route('clinician.review')->with('status', __('clinician.approved'));
    }

    public function pdf(GenerateLeafletRequest $request, RendersPdf $renderer): Response|RedirectResponse|StreamedResponse
    {
        $input = $request->session()->get('clinician');
        if (! $this->matchesPreview($input, $request->validated('token'))) {
            return redirect()->route('clinician.create')->with('status', __('clinician.expired'));
        }
        if (! $this->isApproved($input)) {
            return redirect()->route('clinician.review')->with('status', __('clinician.approve_first'));
        }

        try {
            $share = $this->sharing->link($input['share'] ?? null, $input['locale'], $input['approved_hash']);
            if ($share === null && config('clinician.share_days') > 0) {
                return redirect()->route('clinician.review')->with('status', __('clinician.approve_first'));
            }
            $doc = ReviewedDocument::restore($input['snapshot'], $share);
        } catch (Throwable) {
            return redirect()->route('clinician.create')->with('status', __('clinician.unavailable'));
        }

        $format = LeafletFormat::from($request->validated('format'));

        return $this->pdfFailure->download($renderer, $doc, $format, $format->filename($doc->locale), stream: true);
    }

    private function isApproved(array $preview): bool
    {
        return is_string($preview['approved_hash'] ?? null)
            && hash_equals($preview['approved_hash'], ReviewedDocument::hash($preview['snapshot']));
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
