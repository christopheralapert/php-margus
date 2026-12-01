<table width="100%" autosize="1" class="redflag-contacts mt-s4"><tr>
    <td width="75mm" class="redflag-clinic">
        <table width="100%" autosize="1" class="redflag-clinic-lines">
            <tr><td class="strong contact-gap">{{ __('pdf.call_clinic', [], $doc->locale) }}</td></tr>
            <tr><td class="phone-xl contact-gap">{{ $settings->get('clinic.phone') }}</td></tr>
            <tr><td>{{ __('pdf.after_hours', ['phone' => $settings->get('clinic.after_hours_phone')], $doc->locale) }}</td></tr>
        </table>
    </td>
    <td width="32mm">
        <table width="32mm" autosize="1" class="emergency-pill">
            <tr><td class="emergency-cap">{!! $icons->emergencyCap(false) !!}</td></tr>
            <tr><td class="emergency-body">
                <div class="label">{{ __('pdf.emergency', [], $doc->locale) }}</div>
                <div class="emergency-xxl">{{ $settings->get('clinic.emergency') }}</div>
            </td></tr>
            <tr><td class="emergency-cap">{!! $icons->emergencyCap(true) !!}</td></tr>
        </table>
    </td>
</tr></table>
