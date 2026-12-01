@inject('icons', 'App\Services\Leaflet\PdfIcons')
@inject('advice', 'App\Services\Leaflet\PdfAdvice')
@php
    $steps = $procedure->timelineSteps;
    $topics = $advice->topics($procedure, $doc->locale, $doc);
@endphp
<div class="clinician-procedure">
    <div class="keep">
        <div class="clinician-section-title" style="border-color: {{ $theme->base() }}; background-color: {{ $theme->tint() }};">
            <div class="label" style="color: {{ $theme->dark() }};">{{ mb_strtoupper($doc->text($procedure->category, 'name')) }}</div>
            <h1 style="color: {{ $theme->dark() }};">{{ $doc->text($procedure, 'name') }}</h1>
        </div>
        <p class="clinician-section-summary">{{ $doc->text($procedure, 'summary') }}</p>
        @if ($steps->isNotEmpty())
            <h2 class="clinician-timeline-heading" style="color: {{ $theme->dark() }};">{{ __('pdf.recovery_timeline', [], $doc->locale) }}</h2>
            @include('pdf.a5.clinician-phase', ['step' => $steps->first()])
        @endif
    </div>
    @foreach ($steps->skip(1) as $step)
        @include('pdf.a5.clinician-phase')
    @endforeach
    @include('pdf.a5.clinician-cards')
    @if ($topics !== [])
        <div class="general-topics keep mb-s6 clinician-topics">
            @unless (count($topics) === 1 && $topics[0]['section'] === 'pain')
                <h2 style="color: {{ $theme->dark() }};">{{ __('pdf.everyday_life', [], $doc->locale) }}</h2>
            @endunless
            @foreach ($topics as $topic)
                @include('pdf.a5.general-topic-row', ['first' => $loop->first])
            @endforeach
        </div>
    @endif
</div>
