<pagebreak page-selector="redflags" />
@if ($doc->personalized)<div class="clinician-warning">@endif
@include('pdf.a5.redflag')
@include('pdf.a5.followup', ['procedures' => array_column($doc->sections, 'procedure')])
@if ($doc->personalized)</div>@endif
