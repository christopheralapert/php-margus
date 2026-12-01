@inject('icons', 'App\Services\Leaflet\PdfIcons')
<h1 class="clinician-count-title" style="color: {{ $primary->dark() }};">{{ preg_replace('/(?<=\d) /u', "\u{00A0}", __('pdf.multi_procedure_title', ['count' => count($doc->sections)], $doc->locale)) }}</h1>
<table width="100%" autosize="1" class="clinician-procedure-list">
    @foreach (array_chunk($doc->sections, 2) as $pair)
        <tr>
            @foreach ($pair as ['procedure' => $treatment, 'theme' => $treatmentTheme])
                <td width="5%" class="procedure-dot">{!! $icons->dot($treatmentTheme->base(), 2.5) !!}</td>
                <td width="45%">{{ $doc->text($treatment, 'name') }}</td>
            @endforeach
            @if (count($pair) === 1)<td width="5%"></td><td width="45%"></td>@endif
        </tr>
    @endforeach
</table>
@if ($teeth = $doc->treatmentTeeth())
    <p class="clinician-teeth"><b>{{ $teeth }}</b></p>
@endif
