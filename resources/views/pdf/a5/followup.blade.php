@inject('icons', 'App\Services\Leaflet\PdfIcons')
@inject('settings', 'App\Support\Settings')
@php($secondary = new \App\Services\Leaflet\ThemeColor($settings->get('brand.colors')['secondary']))
@foreach (collect($procedures)->filter(fn ($procedure) => filled($doc->text($procedure, 'follow_up'))) as $followupProcedure)
    <div class="followup-box keep mb-s6" style="background-color: {{ $secondary->tint() }};">
        @if ($loop->first || ! $doc->personalized)
            <table width="100%" autosize="1" class="box-heading mb-s3"><tr>
                <td width="8mm">{!! $icons->image('calendar', $secondary->dark(), 5) !!}</td>
                <td><h2 style="color: {{ $secondary->dark() }};">{{ __('pdf.follow_up', [], $doc->locale) }}</h2></td>
            </tr></table>
        @endif
        @if (count($doc->sections) > 1 && ! $doc->personalized)
            <p class="strong">{{ $doc->text($followupProcedure, 'name') }}</p>
        @endif
        @php($showDate = $doc->date && ($loop->first || ! $doc->personalized))
        <p class="{{ $showDate ? '' : 'box-last' }}">@if ($doc->personalized && count($doc->sections) > 1)<b>{{ $doc->text($followupProcedure, 'name') }}</b> · @endif{{ $doc->text($followupProcedure, 'follow_up') }}</p>
        @if ($showDate)
            <p class="box-last">{{ __('pdf.procedure_date', ['date' => $doc->formattedDate()], $doc->locale) }}</p>
        @endif
    </div>
@endforeach
