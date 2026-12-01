@php
    $primary = new \App\Services\Leaflet\ThemeColor($settings->get('brand.colors')['primary']);
    $procedure = $doc->sections[0]['procedure'];
    $art = $procedure->cover_illustration_path ?: $procedure->illustration_path;
    $many = count($doc->sections) > 2;
@endphp
<div class="clinician-brand mb-s6">
    @if (is_file(public_path($settings->get('brand.logo_path'))))
        <img src="{{ public_path($settings->get('brand.logo_path')) }}" width="36mm" alt="{{ $settings->localized('clinic.name', $doc->locale) }}">
    @endif
</div>
<table width="100%" autosize="1" class="clinician-hero mb-s6" style="background-color: {{ $primary->tint() }};">
    <tr>
        <td>
            @if ($many)
                @include('pdf.clinician-procedure-list')
            @else
                <p>{{ __('pdf.title', [], $doc->locale) }}</p>
                <h1 style="color: {{ $primary->dark() }};">@include('pdf.clinician-title')</h1>
            @endif
        </td>
        @if (! $many && $art && is_file(public_path($art)))
            <td width="30mm" style="padding-left: 0;"><img src="{{ public_path($art) }}" width="25mm" alt=""></td>
        @endif
    </tr>
</table>
@if ($doc->firstName || $doc->date)
    <p class="mb-s6">
        @if ($doc->firstName){{ __('pdf.recipient', ['name' => $doc->firstName], $doc->locale) }}@endif
        @if ($doc->firstName && $doc->date) · @endif
        {{ $doc->formattedDate() }}
    </p>
@endif
@include('pdf.clinician-instructions')
@if ($doc->showDraftMarks())
    <div class="draft-notice mt-s6">{{ __('pdf.draft_notice', [], $doc->locale) }}</div>
@endif
