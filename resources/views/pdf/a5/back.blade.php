@inject('icons', 'App\Services\Leaflet\PdfIcons')
@inject('qrCodes', 'App\Services\Leaflet\QrCodeFactory')
@php
    $onlineUrl = $doc->personalized
        ? ($doc->share?->url ?? route('home', ['locale' => $doc->locale]))
        : (new \App\Services\Leaflet\OnlineLeafletUrl($doc))->onlineUrl();
    $displayUrl = strlen($onlineUrl) > 60 ? preg_replace('~^https?://~', '', $onlineUrl) : $onlineUrl;
    $qrCaption = $doc->share
        ? __('pdf.shared_qr_caption', ['date' => $doc->share->expiresAt->format('d.m.Y')], $doc->locale)
        : __($doc->personalized ? 'pdf.clinician_qr_caption' : 'pdf.qr_caption', [], $doc->locale);
    $primary = new \App\Services\Leaflet\ThemeColor($settings->get('brand.colors')['primary']);
    $contacts = [
        'phone' => $settings->get('clinic.phone'),
        'moon' => __('pdf.back_after_hours', ['phone' => $settings->get('clinic.after_hours_phone')], $doc->locale),
        'mail' => $settings->get('clinic.email'),
        'pin' => $settings->localized('clinic.address', $doc->locale),
        'clock' => $settings->localized('clinic.hours', $doc->locale),
    ];
    $bleed = $printMode ? config('leaflet.print.bleed') : 0;
    $offsetX = $printMode ? (config('leaflet.print.sheet')[0] - 148) / 2 : 0;
    $offsetY = $printMode ? (config('leaflet.print.sheet')[1] - 210) / 2 : 0;
@endphp
@unless ($compactBack ?? false)
<div class="back-logo mb-s4">
    @if (is_file(public_path($settings->get('brand.logo_path'))))
        <img src="{{ public_path($settings->get('brand.logo_path')) }}" width="40mm" alt="{{ $settings->localized('clinic.name', $doc->locale) }}">
    @endif
</div>
@endunless
<h2 class="back-name">{{ $settings->localized('clinic.name', $doc->locale) }}</h2>
@if ($doc->personalized)
<table width="100%" autosize="1" class="back-qr {{ ($compactBack ?? false) ? 'mb-s2' : 'mb-s4' }}"><tr>
    <td>
@endif
<table width="100%" autosize="1" class="back-contacts{{ ($compactBack ?? false) ? ' compact-contacts' : '' }}">
    @foreach ($contacts as $icon => $text)
        <tr><td width="8mm">{!! $icons->image($icon, $primary->dark(), 5) !!}</td><td>{{ $text }}</td></tr>
    @endforeach
</table>
@if ($doc->personalized)
    </td>
    <td width="54mm" class="back-qr-caption" style="text-align: center;">
        <img src="{{ $qrCodes->dataUri($onlineUrl, quietZone: true) }}" width="28mm" height="28mm" alt="{{ $qrCaption }}"><br>
        {{ $qrCaption }}
    </td>
</tr></table>
@else
<table width="100%" autosize="1" class="back-qr mt-s6 mb-s6">
    <tr>
        <td width="32mm"><img src="{{ $qrCodes->dataUri($onlineUrl) }}" width="32mm" height="32mm" alt="{{ $qrCaption }}"></td>
        <td class="back-qr-caption">
            <p>{{ $qrCaption }}</p>
            <div class="back-small">{!! implode('&#8203;', array_map(e(...), mb_str_split($displayUrl))) !!}</div>
        </td>
    </tr>
</table>
@endif
<div class="back-emergency {{ ($compactBack ?? false) ? 'mb-s4' : 'mb-s6' }}">{!! str_replace('112', '<b>112</b>', e(__('pdf.back_emergency', [], $doc->locale))) !!}</div>
<div class="back-disclaimer {{ ($compactBack ?? false) ? 'mb-s2' : 'mb-s6' }}">{{ $settings->localized('leaflet.disclaimer', $doc->locale) }} {{ __('pdf.back_contact', [], $doc->locale) }}</div>
<p class="back-small">{{ __('pdf.created', ['date' => \App\Support\DateFormat::date(now(), $doc->locale), 'version' => config('leaflet.content_version', 'v1')], $doc->locale) }}</p>
<div style="position: absolute; top: {{ $offsetY + 198 }}mm; left: {{ $offsetX - $bleed }}mm; width: {{ 148 + 2 * $bleed }}mm; height: {{ 12 + $bleed }}mm; background-color: #F3F7FC;"></div>
