@foreach ($doc->sections as ['procedure' => $treatment])
    {{ $doc->text($treatment, 'name') }}@unless ($loop->last)<br>@endunless
@endforeach
@if ($teeth = $doc->treatmentTeeth())
    @if (count($doc->sections) === 1) · @else<br>@endif{{ preg_replace('/ /u', "\u{00A0}", $teeth, 1) }}
@endif
