@extends('layouts.patient')
@section('content')
    <h1 class="text-3xl font-semibold">{{ $doc->title() }}</h1>
    @include('wizard.personal-details')
    @if ($doc->showDraftMarks())
        <p class="mt-4 text-sm">{{ __('wizard.draft') }}</p>
    @endif
    <p class="mt-4">{{ __('clinician.review_help') }}</p>

    @if ($errors->any())
        <ul role="alert" class="mt-4 rounded-xl bg-red-50 p-4 text-red-900">
            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif

    <div class="mt-6 flex flex-wrap items-center gap-4">
        <a href="{{ route('clinician.create') }}" class="inline-flex min-h-11 items-center underline">{{ __('clinician.revise') }}</a>
        <a href="#edit-leaflet" class="inline-flex min-h-11 items-center underline">{{ __('clinician.edit_sections') }}</a>
    </div>

    @include('leaflet._content')

    @if ($doc->clinicianInstructions)
        <h2>{{ __('clinician.pdf.heading') }}</h2>
        <ul>
            @foreach ($doc->clinicianInstructions as $instruction)
                <li><strong>{{ $instruction['label'] }}</strong> <span class="whitespace-pre-wrap">{{ $instruction['text'] }}</span></li>
            @endforeach
        </ul>
    @endif

    @if ($doc->reviewFlags)
        <h2>{{ __('clinician.review_flags') }}</h2>
        <ul>
            @foreach ($doc->reviewFlags as $flag)
                <li>{{ $flag }}</li>
            @endforeach
        </ul>
    @endif

    <details id="edit-leaflet" class="mt-8 rounded-xl border border-slate-300 p-4" @if ($errors->any()) open @endif>
        <summary class="min-h-11 cursor-pointer py-2 font-semibold">{{ __('clinician.edit_sections') }}</summary>
        <form method="POST" action="{{ route('clinician.update') }}" class="space-y-6">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            @foreach ($fields as $index => $section)
                <details class="rounded-xl border border-slate-200 p-4">
                    <summary class="min-h-11 cursor-pointer py-2 font-semibold">{{ $doc->text($doc->sections[$index]['procedure'], 'name') }}</summary>
                    <div class="space-y-4">
                        @foreach ($section as $key => [$model, $field, $label])
                            <div>
                                <label for="edit-{{ $index }}-{{ $key }}" class="block font-semibold">{{ $label }}</label>
                                <textarea id="edit-{{ $index }}-{{ $key }}" name="edits[{{ $index }}][{{ $key }}]" rows="2" maxlength="{{ in_array($field, ['name', 'marker', 'title'], true) ? 180 : 1000 }}" class="mt-1 w-full rounded-xl border-slate-400">{{ old("edits.$index.$key", $doc->text($model, $field)) }}</textarea>
                            </div>
                        @endforeach
                    </div>
                </details>
            @endforeach
            @foreach ($doc->clinicianInstructions as $index => $instruction)
                <div>
                    <label for="edit-instruction-{{ $index }}">{{ $instruction['label'] }}</label>
                    <textarea id="edit-instruction-{{ $index }}" name="edits[instructions][{{ $index }}]" maxlength="1000">{{ old("edits.instructions.$index", $instruction['text']) }}</textarea>
                </div>
            @endforeach
            <button class="min-h-11 rounded-xl border border-brand-primary px-4 font-semibold">{{ __('clinician.save_edits') }}</button>
        </form>
    </details>

    @if (! $approved)
        <form method="POST" action="{{ route('clinician.approve') }}" class="mt-8">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <button class="min-h-12 rounded-xl bg-brand-primary px-6 py-3 font-semibold text-white">{{ __('clinician.approve') }}</button>
        </form>
    @else
    <form method="POST" action="{{ route('clinician.pdf') }}" class="mt-8 flex flex-wrap gap-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <button name="format" value="a5" class="min-h-12 rounded-xl bg-brand-primary px-6 py-3 font-semibold text-white">{{ __('clinician.download') }}</button>
        <button name="format" value="trifold" class="min-h-12 rounded-xl border border-brand-primary px-6 py-3 font-semibold">{{ __('clinician.download_trifold') }}</button>
    </form>
    @endif
@endsection
