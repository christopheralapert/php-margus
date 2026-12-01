@inject('icons', 'App\Services\Leaflet\PdfIcons')
@if ($doc->personalized)<div class="clinician-procedure">@endif
@include('pdf.a5.section-band', [
    'bandIcon' => $icons->category($procedure->category->slug, $theme->base()),
    'bandLabel' => $doc->text($procedure->category, 'name'),
    'bandTitle' => $doc->text($procedure, 'name'),
])
<p class="mb-s6">{{ $doc->text($procedure, 'summary') }}</p>
@include('pdf.a5.timeline')
@unless ($categoryProof ?? false)
    @include('pdf.a5.cards')
    @include('pdf.a5.topics')
@endunless
@if ($doc->personalized)</div>@endif
