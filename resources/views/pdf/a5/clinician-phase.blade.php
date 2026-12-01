<table width="100%" autosize="1" class="clinician-phase"><tr>
    <td width="29mm" class="label" style="color: {{ $theme->dark() }};">{{ mb_strtoupper($step->phase->pdfLabel($doc->locale), 'UTF-8') }}</td>
    <td style="border-left: 0.6mm solid {{ $theme->base() }};">
        <b>{{ $doc->text($step, 'title') }}</b> ·
        {{ $doc->text($step, 'body') }}
    </td>
</tr></table>
