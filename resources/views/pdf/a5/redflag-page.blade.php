<pagebreak page-selector="redflags" />
@if ($doc->personalized)<div class="clinician-warning">@endif
@include('pdf.a5.redflag')
@unless ($followupOnBack ?? false)
    @include('pdf.a5.followup', ['procedures' => array_column($doc->sections, 'procedure')])
@endunless
@if ($doc->personalized)</div>@endif
