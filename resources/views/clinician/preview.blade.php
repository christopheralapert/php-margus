@extends('layouts.patient')

@section('content')
@php
    $current = $approved ? 'download' : 'review';
    $editValue = function ($key, $default) {
        $value = old($key, $default);
        return is_string($value) ? $value : '';
    };
@endphp
<div x-data="{ unsaved: {{ Js::from(is_array(old('edits'))) }} }">
    <ol aria-label="{{ __('clinician.steps.label') }}" class="mb-5 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
        @foreach (['enter', 'review', 'approve', 'download'] as $step)
            <li @if ($step === $current) aria-current="step" @endif
                @class([
                    'rounded-lg border px-3 py-2',
                    'border-brand-primary bg-brand-soft font-semibold' => $step === $current,
                    'border-slate-200 text-slate-600' => $step !== $current,
                ])>
                {{ $loop->iteration }}. {{ __('clinician.steps.'.$step) }}
            </li>
        @endforeach
    </ol>

    <h1 class="text-3xl font-semibold">{{ $doc->title() }}</h1>
    @include('wizard.personal-details')
    @if ($doc->showDraftMarks())
        <p class="mt-4 text-sm">{{ __('wizard.draft') }}</p>
    @endif
    <p class="mt-4">{{ __('clinician.ai_review') }}</p>
    <p class="mt-2 text-sm text-slate-600">{{ __('clinician.review_help') }}</p>

    @if ($approved)
        <p x-show="!unsaved" class="mt-4 rounded-xl border border-green-300 bg-green-50 p-4 font-semibold text-green-900">{{ __('clinician.approved') }}</p>
    @endif

    @if ($doc->reviewFlags)
        <section aria-labelledby="review-flags" class="mt-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-950">
            <h2 id="review-flags" class="text-lg font-semibold">{{ __('clinician.review_flags') }}</h2>
            <ul class="mt-2 list-disc space-y-1 break-words pl-5">
                @foreach ($doc->reviewFlags as $flag)
                    <li>{{ $flag }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($errors->any())
        <ul role="alert" class="mt-4 list-disc rounded-xl bg-red-50 py-4 pl-9 pr-4 text-red-900">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <div class="mt-5 flex flex-wrap items-center gap-x-5 gap-y-2">
        <a href="{{ route('clinician.create') }}" class="inline-flex min-h-11 items-center rounded font-semibold text-brand-primary underline">{{ __('clinician.regenerate') }}</a>
        <a href="#edit-leaflet" @click="$refs.editor.open = true" class="inline-flex min-h-11 items-center rounded font-semibold text-brand-primary underline">{{ __('clinician.edit_sections') }}</a>
    </div>

    @if ($doc->clinicianInstructions)
        <section aria-labelledby="dentist-instructions" class="mt-5 rounded-xl border border-slate-200 bg-brand-soft p-4 sm:p-5">
            <h2 id="dentist-instructions" class="text-xl font-semibold">{{ __('clinician.pdf.heading') }}</h2>
            <dl class="mt-3 space-y-3 break-words">
                @foreach ($doc->clinicianInstructions as $instruction)
                    <div>
                        <dt class="font-semibold">{{ $instruction['label'] }}</dt>
                        <dd class="whitespace-pre-wrap">{{ $instruction['text'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif

    @include('leaflet._content')

    <details id="edit-leaflet" x-ref="editor" class="mt-8 rounded-xl border border-slate-300 p-4" @if ($errors->any()) open @endif>
        <summary class="min-h-11 cursor-pointer py-2 font-semibold">{{ __('clinician.edit_sections') }}</summary>
        <p class="mb-4 text-sm text-slate-600">{{ __('clinician.edit_approval') }}</p>
        <form method="POST" action="{{ route('clinician.update') }}" @input="unsaved = true" class="space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            @foreach ($fields as $index => $section)
                <details class="rounded-xl border border-slate-200 px-4" @if ($errors->has("edits.$index.*") || old("edits.$index")) open @endif>
                    <summary class="min-h-11 cursor-pointer py-3 font-semibold">{{ $doc->text($doc->sections[$index]['procedure'], 'name') }}</summary>
                    <div class="space-y-4 pb-4">
                        @foreach ($section as $key => [$model, $field, $label])
                            @php($errorKey = "edits.$index.$key")
                            <div>
                                <label for="edit-{{ $index }}-{{ $key }}" class="block font-semibold">{{ $label }}</label>
                                <textarea id="edit-{{ $index }}-{{ $key }}" name="edits[{{ $index }}][{{ $key }}]" rows="2" maxlength="{{ match ($field) { 'short' => \App\Services\Clinician\ClinicianContent::SHORT_LIMIT, 'summary_short' => \App\Services\Clinician\ClinicianContent::SUMMARY_SHORT_LIMIT, 'name', 'marker', 'title' => 180, default => 1000 } }}"
                                    @if ($errors->has($errorKey)) aria-invalid="true" aria-describedby="{{ str_replace('.', '-', $errorKey) }}-error" @endif
                                    class="mt-1 min-h-11 w-full rounded-xl border-slate-400">{{ $editValue($errorKey, $doc->text($model, $field, useFallbackLocale: ! in_array($field, ['short', 'summary_short'], true))) }}</textarea>
                                <x-clinician-field-error :field="$errorKey" />
                            </div>
                        @endforeach
                    </div>
                </details>
            @endforeach
            @if ($doc->clinicianInstructions)
                <details class="rounded-xl border border-slate-200 px-4" @if ($errors->has('edits.instructions.*') || old('edits.instructions')) open @endif>
                    <summary class="min-h-11 cursor-pointer py-3 font-semibold">{{ __('clinician.pdf.heading') }}</summary>
                    <div class="space-y-4 pb-4">
                        @foreach ($doc->clinicianInstructions as $index => $instruction)
                            @php($errorKey = "edits.instructions.$index")
                            <div>
                                <label for="edit-instruction-{{ $index }}" class="block font-semibold">{{ $instruction['label'] }}</label>
                                <textarea id="edit-instruction-{{ $index }}" name="edits[instructions][{{ $index }}]" rows="2" maxlength="1000"
                                    @if ($errors->has($errorKey)) aria-invalid="true" aria-describedby="edits-instructions-{{ $index }}-error" @endif
                                    class="mt-1 min-h-11 w-full rounded-xl border-slate-400">{{ $editValue($errorKey, $instruction['text']) }}</textarea>
                                <x-clinician-field-error :field="$errorKey" />
                            </div>
                        @endforeach
                    </div>
                </details>
            @endif
            <button type="submit" class="min-h-11 rounded-xl border border-brand-primary px-4 font-semibold hover:bg-brand-soft">{{ __('clinician.save_edits') }}</button>
        </form>
    </details>

    <div role="status" class="text-sm text-slate-600">
        <p x-cloak x-show="unsaved" class="mt-4">{{ __('clinician.unsaved_edits') }}</p>
    </div>

    @if (! $approved)
        <form method="POST" action="{{ route('clinician.approve') }}" class="mt-6">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <button type="submit" :disabled="unsaved" class="min-h-12 rounded-xl bg-brand-primary px-6 py-3 font-semibold text-white hover:bg-blue-800 disabled:opacity-50">{{ __('clinician.approve') }}</button>
        </form>
    @else
        <form method="POST" action="{{ route('clinician.pdf') }}" class="mt-6 flex flex-wrap gap-3">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <button name="format" value="a5" :disabled="unsaved" class="min-h-12 rounded-xl bg-brand-primary px-6 py-3 font-semibold text-white hover:bg-blue-800 disabled:opacity-50">{{ __('clinician.download') }}</button>
            <button name="format" value="trifold" :disabled="unsaved" class="min-h-12 rounded-xl border border-brand-primary px-6 py-3 font-semibold hover:bg-brand-soft disabled:opacity-50">{{ __('clinician.download_trifold') }}</button>
        </form>
    @endif
</div>
@endsection
