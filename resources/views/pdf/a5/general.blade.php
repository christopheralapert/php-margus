@inject('icons', 'App\Services\Leaflet\PdfIcons')
@php($theme = new \App\Services\Leaflet\ThemeColor($settings->get('brand.colors')['primary']))
<div class="general-section">
@if ($doc->personalized && count($doc->sections) > 1)
    <div class="clinician-section-title" style="border-color: {{ $theme->base() }}; background-color: {{ $theme->tint() }};">
        <h1 style="color: {{ $theme->dark() }};">{{ __('pdf.general_advice', [], $doc->locale) }}</h1>
    </div>
@else
@include('pdf.a5.section-band', [
    'bandIcon' => $icons->image('info', $theme->on(), 12),
    'bandLabel' => __('pdf.general_label', [], $doc->locale),
    'bandTitle' => __('pdf.general_advice', [], $doc->locale),
])
<div class="general-chips mb-s6">
    @foreach ($doc->sections as $covered)
        <p class="strong general-chip">{!! $icons->dot($covered['theme']->base(), 3) !!}&#160;{{ str_replace(' ', "\u{00A0}", $doc->text($covered['procedure'], 'name')) }}</p>
    @endforeach
</div>
@endif
@include($doc->personalized && count($doc->sections) > 1 ? 'pdf.a5.clinician-cards' : 'pdf.a5.cards')
@include('pdf.a5.general-topics')
</div>
