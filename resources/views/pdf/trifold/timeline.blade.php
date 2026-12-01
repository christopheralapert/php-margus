<h2 style="color: {{ $theme->dark() }};">{{ $t('pdf.recovery_timeline') }}</h2>
@foreach ($groups as $items)
    @if (count($doc->sections) > 1)<p class="strong {{ $doc->personalized ? 'copy' : 'block' }}" style="color: {{ $items->first()['theme']->dark() }};">{{ $items->first()['heading'] }}</p>@endif
    @foreach ($items as $block)
        @if (isset($block['summary']))
            <p class="clinician-summary">{{ $block['summary'] }}</p>
            @continue
        @endif
        @if ($doc->personalized)
            <div class="clinician-step">
                <table width="100%" autosize="1"><tr>
                    <td width="20mm" class="step-marker" style="color: {{ $block['theme']->dark() }};">{{ $block['label'] }}</td>
                    <td><b>{{ $block['title'] }}</b><br>{{ $block['text'] }}</td>
                </tr></table>
            </div>
            @continue
        @endif
        <div class="timeline-step" style="border-color: {{ $block['theme']->base() }};">
            <table width="100%" autosize="1" class="heading"><tr>
                <td width="9mm">{!! $icons->timelineCircle(min(4, $block['number']), $block['theme']) !!}</td>
                <td style="background-color: {{ $block['theme']->tint() }}; color: {{ $block['theme']->dark() }}; padding: 2mm; font-weight: bold;">{{ $block['label'] }}</td>
            </tr></table>
            <p class="strong copy">{{ $block['title'] }}</p>
            <p>{{ $block['text'] }}</p>
        </div>
    @endforeach
@endforeach
