@extends('layouts.patient')
@section('content')
<h1 class="text-3xl font-semibold">{{ __('clinician.title') }}</h1>
@if (! config('app.demo_mode'))
    <p class="mt-5 rounded-xl border border-amber-300 bg-amber-50 p-4">{{ __('clinician.disclaimer') }}</p>
@endif
@if ($errors->any())<div role="alert" class="mt-5 bg-red-50 p-4"><p>{{ __('clinician.errors') }}</p><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@php($catalogueEntries = collect(old('entries', session('clinician.entries', [])))->filter(fn ($entry) => is_string($entry['slug'] ?? null)))
@php($selected = old('selected', $catalogueEntries->pluck('slug')->all()))
@php($entryNotes = old('entry_notes', $catalogueEntries->pluck('note', 'slug')->all()))
<form method="POST" action="{{ route('clinician.preview') }}" class="mt-8 space-y-6" x-data="clinicianPicker({{ Js::from($selected) }}, {{ Js::from($common->concat($other)->map(fn ($p) => ['slug' => $p->slug, 'name' => $p->getTranslation('name', app()->getLocale())])->values()) }}, {{ Js::from($entryNotes) }}, {{ Js::from(__('clinician.remove')) }})" @submit="startSubmission($event)" @pageshow.window="submitting = false" :aria-busy="submitting">
    @csrf
    <input type="hidden" name="submission" value="{{ \Illuminate\Support\Str::uuid() }}">
    <p id="choose-help">{{ __('clinician.choose') }}</p>
    <div x-cloak>
        <h2 class="text-xl font-semibold">{{ __('clinician.fast') }}</h2>
        <div class="mt-3 flex flex-wrap gap-2">
            @foreach ($common as $procedure)
                <button type="button" @click="add({{ Js::from($procedure->slug) }})" :disabled="!canAdd({{ Js::from($procedure->slug) }})" class="min-h-11 rounded-xl border border-brand-primary px-4 disabled:opacity-50">{{ $procedure->getTranslation('name', app()->getLocale()) }}</button>
            @endforeach
        </div>
        <label for="procedure-add" class="mt-5 block font-semibold">{{ __('clinician.other') }}</label>
        <select id="procedure-add" x-model="choice" class="mt-2 min-h-11 w-full rounded-xl border-slate-400">
            <option value="">{{ __('clinician.choose_option') }}</option>
            <template x-for="procedure in procedures" :key="procedure.slug"><option :value="procedure.slug" x-text="procedure.name"></option></template>
        </select>
        <button type="button" @click="add(choice); choice = ''" :disabled="!canAdd(choice)" class="mt-2 min-h-11 rounded-xl border border-brand-primary px-4 disabled:opacity-50">{{ __('clinician.add') }}</button>
        <ul class="mt-5 space-y-3" aria-live="polite">
            <template x-for="slug in selected" :key="slug">
                <li class="rounded-xl border border-slate-300 p-3">
                    <input type="hidden" name="selected[]" :value="slug">
                    <div class="flex flex-wrap items-center justify-between gap-2"><span class="font-semibold" x-text="nameFor(slug)"></span><button type="button" @click="remove(slug)" :aria-label="removeLabel + ' ' + nameFor(slug)" class="min-h-11 rounded border px-3">{{ __('clinician.remove') }}</button></div>
                    <label :for="'chip-' + slug" class="block text-sm font-semibold">{{ __('clinician.note') }}</label>
                    <input :id="'chip-' + slug" :name="'entry_notes[' + slug + ']'" x-model="notes[slug]" maxlength="120" class="mt-2 min-h-11 w-full rounded-xl border-slate-400">
                </li>
            </template>
        </ul>
    </div>
    <noscript>
    @foreach ([$common, $other] as $group)
        <fieldset class="space-y-3"><legend class="text-xl font-semibold">{{ $loop->first ? __('clinician.fast') : __('clinician.other') }}</legend>
        @foreach ($group as $procedure)
            <div class="rounded-xl border border-slate-300 p-3">
                <label class="flex min-h-11 items-center gap-3 font-semibold">
                    <input type="checkbox" name="selected[]" value="{{ $procedure->slug }}" x-model="selected" :disabled="!canSelect({{ Js::from($procedure->slug) }})" @checked(in_array($procedure->slug, $selected, true)) aria-describedby="choose-help" class="h-5 w-5 rounded border-slate-400 text-brand-primary">
                    {{ $procedure->getTranslation('name', app()->getLocale()) }}
                </label>
                <div x-show="selected.includes({{ Js::from($procedure->slug) }})">
                    <label for="note-{{ $procedure->id }}" class="block text-sm font-semibold">{{ __('clinician.note') }} — {{ $procedure->getTranslation('name', app()->getLocale()) }}</label>
                    <input id="note-{{ $procedure->id }}" name="entry_notes[{{ $procedure->slug }}]" value="{{ $entryNotes[$procedure->slug] ?? '' }}" maxlength="120" class="mt-2 min-h-11 w-full rounded-xl border-slate-400">
                </div>
            </div>
        @endforeach
        </fieldset>
    @endforeach
    </noscript>
    <div>
        <label for="circumstances" class="block font-semibold">{{ __('clinician.circumstances') }}</label>
        <textarea id="circumstances" name="circumstances" @if (config('app.demo_mode')) aria-describedby="demo-data-help" @endif maxlength="500" rows="3" class="mt-2 w-full rounded-xl border-slate-400">{{ old('circumstances', session('clinician.circumstances')) }}</textarea>
    </div>
    <div><label for="notes" class="block font-semibold">{{ __('clinician.notes') }}</label><textarea id="notes" name="notes" @if (config('app.demo_mode')) aria-describedby="demo-data-help" @endif maxlength="500" rows="4" class="mt-2 w-full rounded-xl border-slate-400">{{ old('notes', session('clinician.notes')) }}</textarea></div>
    @if (config('app.demo_mode'))
        <p id="demo-data-help" class="text-sm text-slate-600">{{ __('clinician.demo_data_help') }}</p>
    @endif
    <div><label for="first_name" class="block font-semibold">{{ __('clinician.first_name') }}</label><input id="first_name" name="first_name" value="{{ old('first_name', session('clinician.firstName')) }}" maxlength="40" autocomplete="given-name" class="mt-2 min-h-11 w-full rounded-xl border-slate-400"></div>
    <div><label for="date" class="block font-semibold">{{ __('clinician.date') }}</label><input id="date" name="date" value="{{ old('date', session('clinician.date') ? \App\Support\DateFormat::input(\Carbon\CarbonImmutable::parse(session('clinician.date'))) : '') }}" inputmode="numeric" maxlength="10" placeholder="{{ __('wizard.date_placeholder') }}" aria-describedby="date-hint" class="mt-2 min-h-11 w-full rounded-xl border-slate-400"><p id="date-hint" class="mt-2 text-sm">{{ __('wizard.date_hint') }}</p></div>
    <div><p id="consent-help">{{ __('clinician.consent_help') }}</p><label for="consent" class="mt-4 flex min-h-11 items-start gap-3"><input id="consent" name="consent" type="checkbox" value="1" @checked(old('consent')) aria-describedby="consent-help" class="mt-1 h-5 w-5"><span>{{ __('clinician.consent') }}</span></label></div>
    <button type="submit" :disabled="selected.length === 0 || submitting" class="min-h-12 rounded-xl bg-brand-primary px-7 py-3 font-semibold text-white disabled:opacity-50"><span x-show="!submitting">{{ __(session()->has('clinician.token') ? 'clinician.regenerate' : 'clinician.preview') }}</span><span x-cloak x-show="submitting" role="status">{{ __('clinician.loading') }}</span></button>
</form>
@endsection
