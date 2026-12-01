@if ($doc->clinicianInstructions !== [])
    @foreach ($doc->clinicianInstructions as $instruction)
        <div class="clinician-instruction" style="background-color: {{ $primary->tint() }}; border-color: {{ $primary->base() }};">
            @if ($loop->first)
                <h2 style="color: {{ $primary->dark() }};">{{ __('clinician.pdf.heading', [], $doc->locale) }}</h2>
            @endif
            <p><b>{{ $instruction['label'] }}</b><br>@foreach (preg_split('/\R/u', $instruction['text']) as $line){{ $line }}@unless ($loop->last)<br>@endunless @endforeach</p>
        </div>
    @endforeach
@endif
