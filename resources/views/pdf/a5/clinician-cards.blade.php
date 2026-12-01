@inject('icons', 'App\Services\Leaflet\PdfIcons')
@php
    $cards = collect([\App\Enums\AdviceSection::Do, \App\Enums\AdviceSection::Dont])
        ->mapWithKeys(fn ($section) => [$section->value => ($isGeneral ?? false)
            ? ($doc->general()[$section->value] ?? collect())
            : $doc->advice($procedure, $section)])
        ->map(fn ($items) => $items->map(fn ($item) => trim($doc->text($item, 'text')))->filter())
        ->filter(fn ($items) => $items->isNotEmpty());
@endphp
@if ($cards->isNotEmpty())
    <table width="100%" autosize="1" class="clinician-cards"><tr>
        @foreach ($cards as $key => $items)
            @php
                $colors = config('leaflet.colors.'.$key);
                $icon = $key === 'do' ? 'check' : 'cross';
            @endphp
            <td width="{{ $cards->count() === 2 ? '49%' : '100%' }}" class="clinician-card-cell" style="background-color: {{ $colors['tint'] }}; border-left: 0.8mm solid {{ $colors['base'] }};">
                <h2 style="color: {{ $colors['dark'] }};">{!! $icons->image($icon, $colors['base'], 3) !!} {{ __('pdf.cards.'.$key, [], $doc->locale) }}</h2>
                <ul>
                    @foreach ($items as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            </td>
            @if ($loop->first && $cards->count() === 2)<td width="2%"></td>@endif
        @endforeach
    </tr></table>
@endif
