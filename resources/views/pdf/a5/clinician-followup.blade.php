@php
    $followUps = collect(array_column($doc->sections, 'procedure'))->filter(fn ($procedure) => filled($doc->text($procedure, 'follow_up')));
    $secondary = new \App\Services\Leaflet\ThemeColor($settings->get('brand.colors')['secondary']);
@endphp
@if ($followUps->isNotEmpty())
    <div class="clinician-followup mb-s4" style="background-color: {{ $secondary->tint() }};">
        <div class="keep">
            <h2 style="color: {{ $secondary->dark() }};">{{ __('pdf.follow_up', [], $doc->locale) }}</h2>
            @include('pdf.a5.clinician-visit', ['visit' => $followUps->first()])
        </div>
        @foreach ($followUps->skip(1) as $visit)
            @include('pdf.a5.clinician-visit')
        @endforeach
    </div>
@endif
