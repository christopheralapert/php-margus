@inject('icons', 'App\Services\Leaflet\PdfIcons')
@inject('advice', 'App\Services\Leaflet\PdfAdvice')
@inject('settings', 'App\Support\Settings')
<div class="redflag-box keep mb-s6">
    <div class="redflag-band">
        <table width="100%" autosize="1" class="box-heading"><tr>
            <td width="10mm">{!! $icons->image('warning-triangle', '#FFFFFF', 7) !!}</td>
            <td><h2 style="color: #FFFFFF; font-family: nunito; font-weight: bold; font-size: 16pt; line-height: 20pt;">{{ mb_strtoupper(__('pdf.red_flags', [], $doc->locale), 'UTF-8') }}</h2></td>
        </tr></table>
    </div>
    <div class="redflag-body">
        @if ($doc->personalized) @include('pdf.a5.redflag-contacts') @endif
        <table width="100%" autosize="1" class="redflag-item">
        @php($previousProcedureId = null)
        @foreach ($advice->redFlags($doc) as $flag)
            @php($newGroup = count($doc->sections) > 1 && $flag['procedure'] && $previousProcedureId !== $flag['procedure']->id)
            @if ($newGroup && ! $doc->personalized)
                <tr>
                    <td colspan="2" class="redflag-group">{!! $icons->dot($flag['theme']->base(), 3) !!} {{ $doc->text($flag['procedure'], 'name') }}</td>
                </tr>
            @endif
            @php($previousProcedureId = $flag['procedure']?->id)
            <tr>
                <td width="6mm" class="redflag-dot">{!! $icons->dot('#D93B3B', 2.5) !!}</td>
                <td width="104mm">
                    @if ($newGroup && $doc->personalized)
                        <b>{{ $doc->text($flag['procedure'], 'name') }}</b> ·
                    @endif
                    {{ $doc->text($flag['item'], 'text') }}
                </td>
            </tr>
        @endforeach
        </table>
        @unless ($doc->personalized) @include('pdf.a5.redflag-contacts') @endunless
    </div>
</div>
