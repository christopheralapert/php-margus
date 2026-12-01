<div class="followup">
    <h2>{{ $t('pdf.follow_up') }}</h2>
    <ul>
        @foreach ($followUps as $item)
            <li>@if ($item['label'])<b>{{ $item['label'] }}</b> · @endif{{ $item['text'] }}</li>
        @endforeach
    </ul>
</div>
