<!DOCTYPE html>
<html lang="{{ $doc->locale }}">
<head>
    <meta charset="utf-8">
</head>
<body>
    <htmlpageheader name="primary">
        @include('pdf.a5.strip', ['color' => $settings->get('brand.colors')['primary']])
    </htmlpageheader>
    @foreach ($doc->sections as $index => $section)
        <htmlpageheader name="section-{{ $index }}">
            @include('pdf.a5.strip', ['color' => $section['theme']->base()])
        </htmlpageheader>
    @endforeach
    <htmlpagefooter name="running">@include('pdf.a5.footer')</htmlpagefooter>
    <htmlpageheader name="redflags">
        @include('pdf.a5.strip', ['color' => '#D93B3B'])
    </htmlpageheader>
    @php($flow = $doc->personalized && count($doc->sections) > 1 && ! ($categoryProof ?? false))

    @unless ($categoryProof ?? false)
        @if ($doc->personalized)
            @include('pdf.a5.clinician-cover')
        @else
            @include('pdf.a5.cover')
        @endif
        @if ($doc->general() !== [])
            <pagebreak page-selector="general" />
            @include('pdf.a5.general', ['isGeneral' => true])
        @endif
    @endunless

    @foreach ($doc->sections as $index => $section)
        @if (! $flow)
            <pagebreak page-selector="section-{{ $index }}" />
        @elseif ($loop->first && $doc->general() === [])
            <pagebreak page-selector="general" />
        @endif
        @include($flow ? 'pdf.a5.clinician-procedure' : 'pdf.a5.procedure', $section)
    @endforeach
    @unless ($categoryProof ?? false)
        @include('pdf.a5.redflag-page', ['followupOnBack' => $flow])
        @for ($note = 0; $note < ($notesPages ?? 0); $note++)
            <pagebreak page-selector="notes" />
            @include('pdf.a5.notes')
        @endfor
        <pagebreak page-selector="back" />
        @if ($flow)
            @include('pdf.a5.clinician-followup')
        @endif
        @include('pdf.a5.back', ['compactBack' => $flow])
    @endunless
</body>
</html>
