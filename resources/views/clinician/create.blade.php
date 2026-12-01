@extends('layouts.patient')

@section('content')
@php
    $previous = session('clinician.locale') === app()->getLocale() ? session('clinician', []) : [];
    $oldInput = session()->has('_old_input');
    $string = fn ($value) => is_string($value) ? $value : '';
    $value = fn ($key, $default = '') => $string(old($key, $oldInput ? '' : $default));
    $catalogue = $common->concat($other)->mapWithKeys(fn ($procedure) => [
        $procedure->slug => ['slug' => $procedure->slug, 'name' => $procedure->getTranslation('name', app()->getLocale())],
    ]);
    $groups = config('clinician.dental_shortcuts');
    $shortcuts = collect($groups)->pluck('items')->flatten(1)->map(fn ($item) => [
        ...$item, 'name' => __('clinician.shortcuts.'.$item['key']),
    ])->keyBy('key');
    $entries = collect((array) old('entries', $oldInput ? [] : ($previous['entries'] ?? [])))->map(function ($entry, $index) use ($catalogue, $errors, $string) {
        $slug = $string(data_get($entry, 'slug'));
        $name = $string(data_get($entry, 'name'));
        return [
            'slug' => $slug,
            'name' => $slug ? ($catalogue[$slug]['name'] ?? $slug) : $name,
            'note' => $string(data_get($entry, 'note')),
            'errors' => [
                'entry' => $errors->first("entries.$index") ?: $errors->first("entries.$index.slug") ?: $errors->first("entries.$index.name"),
                'note' => $errors->first("entries.$index.note"),
            ],
        ];
    })->values();
    $dentalFields = [
        'teeth' => ['hint' => __('clinician.dental.teeth_hint')],
        'location' => ['type' => 'select', 'options' => __('clinician.dental.locations')],
        'sutures' => ['type' => 'radio', 'options' => __('clinician.dental.suture_options')],
        'temporary_restoration' => ['type' => 'radio', 'options' => __('clinician.dental.yes_no')],
        'anaesthesia' => ['type' => 'radio', 'options' => __('clinician.dental.anaesthesia_options')],
        'medication' => ['type' => 'textarea', 'maxlength' => 500, 'hint' => __('clinician.dental.medication_hint')],
        'follow_up' => ['type' => 'textarea', 'maxlength' => 300],
    ];
    $dental = collect($dentalFields)->mapWithKeys(fn ($field, $key) => [$key => $value('dental.'.$key, $previous['dental'][$key] ?? '')]);
    $picker = [
        'entries' => $entries,
        'catalogue' => $catalogue->values(),
        'shortcuts' => $shortcuts->values(),
        'dental' => $dental,
        'dentalErrors' => $dental->keys()->filter(fn ($key) => $errors->has('dental.'.$key))->values(),
        'searchUrl' => route('clinician.procedures'),
        'progress' => __('clinician.progress'),
        'labels' => [
            'limit' => __('clinician.limit'),
            'selected' => __('clinician.already_selected'),
        ],
    ];
    $date = isset($previous['date']) ? \App\Support\DateFormat::input(\Carbon\CarbonImmutable::parse($previous['date'])) : '';
    $consent = $oldInput ? old('consent') === '1' : filled($previous['firstName'] ?? null) || $date !== '';
    $demo = config('app.demo_mode');
@endphp

<h1 class="text-3xl font-semibold">{{ __('clinician.title') }}</h1>
@if (! $demo)
    <p class="mt-5 rounded-xl border border-amber-300 bg-amber-50 p-4">{{ __('clinician.disclaimer') }}</p>
@endif
@if ($errors->any())
    <p id="clinician-errors" role="alert" class="mt-5 rounded-xl bg-red-50 p-4 text-red-900">{{ __('clinician.errors') }}</p>
@endif

<div class="mt-8" x-data="clinicianPicker({{ Js::from($picker) }})" @pageshow.window="resetSubmission()">
    <form x-ref="form" method="POST" action="{{ route('clinician.preview') }}" class="space-y-8" @submit="startSubmission($event)" :aria-busy="submitting.toString()">
        @csrf
        <input type="hidden" name="submission" value="{{ \Illuminate\Support\Str::uuid() }}">

        <section x-cloak aria-labelledby="procedure-label" class="space-y-4">
            <div class="relative flex flex-col items-start gap-2 sm:flex-row sm:items-end" @click.outside="closeOptions()">
                <div class="w-full sm:max-w-lg">
                    <label id="procedure-label" for="procedure-search" class="block font-semibold">{{ __('clinician.search') }}</label>
                    <input id="procedure-search" x-ref="search" type="text" role="combobox" autocomplete="off" maxlength="120"
                        aria-autocomplete="list" aria-controls="procedure-options" aria-expanded="false"
                        :aria-expanded="suggestionsVisible.toString()"
                        :aria-activedescendant="suggestionsVisible && active >= 0 ? 'procedure-option-' + active : null"
                        aria-describedby="choose-help{{ $errors->has('entries') ? ' entries-error' : '' }}"
                        @if ($errors->has('entries')) aria-invalid="true" @endif
                        :value="query" @input="if (!$event.isComposing) queueSearch($event.target.value)" @compositionend="queueSearch($event.target.value)"
                        @focus="searchOpen = !!typedName" @blur="closeOptions()"
                        @keydown.down="moveOption($event, 1)" @keydown.up="moveOption($event, -1)"
                        @keydown.enter="if (!$event.isComposing) { $event.preventDefault(); addFromInput() }"
                        @keydown.escape="if (searchOpen) { $event.preventDefault(); closeOptions() }"
                        class="mt-2 min-h-11 w-full rounded-xl border-slate-400">
                </div>
                <button type="button" @click="addFromInput()" :disabled="typedName.length < 2 || atLimit"
                    class="min-h-11 rounded-xl border border-brand-primary px-4 font-semibold hover:bg-brand-soft disabled:opacity-50">{{ __('clinician.add') }}</button>
                <ul id="procedure-options" role="listbox" aria-labelledby="procedure-label" x-show="suggestionsVisible"
                    class="absolute left-0 top-full z-10 mt-1 max-h-60 w-full overflow-y-auto rounded-xl border border-slate-300 bg-white p-1 shadow-md sm:max-w-lg">
                    <template x-for="(option, index) in options" :key="option.slug">
                        <li role="option" :id="'procedure-option-' + index" :aria-selected="(active === index).toString()"
                            @pointerdown.prevent @click="chooseOption(option)" :class="{ 'bg-brand-soft ring-1 ring-inset ring-brand-primary': active === index }"
                            class="flex min-h-11 cursor-pointer flex-wrap items-center justify-between gap-x-3 rounded-lg px-3 py-2 hover:bg-brand-soft">
                            <span class="font-semibold" x-text="option.name"></span>
                            <span class="text-sm text-slate-600" x-text="option.category"></span>
                        </li>
                    </template>
                </ul>
            </div>

            <div role="status" class="text-sm text-slate-600">
                <p x-show="searchOpen && searchState === 'loading'">{{ __('clinician.searching') }}</p>
                <p x-show="searchOpen && searchState === 'empty'">{{ __('clinician.no_results') }}</p>
                <p x-show="searchOpen && searchState === 'error'">{{ __('clinician.search_failed') }}</p>
                <p x-show="selectionMessage" x-text="selectionMessage"></p>
            </div>
            <p id="choose-help" class="text-sm text-slate-600">{{ __('clinician.choose') }}</p>
            <x-clinician-field-error field="entries" />
            <p role="status" class="sr-only" x-text="{{ Js::from(__('clinician.selected_count')) }}.replace(':count', entries.length)"></p>

            <ul x-show="entries.length" class="space-y-2" aria-label="{{ __('clinician.selected_procedures') }}">
                <template x-for="(entry, index) in entries" :key="entry.id">
                    <li class="rounded-xl border border-slate-300 px-4 py-2">
                        <input type="hidden" :name="'entries[' + index + '][' + (entry.slug ? 'slug' : 'name') + ']'" :value="entry.slug || entry.name">
                        <div class="flex flex-wrap items-center justify-between gap-x-3">
                            <div class="flex min-w-0 flex-wrap items-center gap-2">
                                <span class="min-w-0 break-words font-semibold" x-text="entry.name"></span>
                                <span class="rounded-full bg-slate-100 px-2 py-1 text-xs font-medium text-slate-700"
                                    x-text="entry.slug ? {{ Js::from(__('clinician.catalogue')) }} : {{ Js::from(__('clinician.custom')) }}"></span>
                            </div>
                            <button type="button" @click="remove(index); $refs.search.focus()"
                                :aria-label="{{ Js::from(__('clinician.remove')) }} + ' ' + entry.name"
                                class="min-h-11 rounded-lg px-3 text-sm font-semibold underline hover:bg-brand-soft">{{ __('clinician.remove') }}</button>
                        </div>
                        <p x-show="entry.errors?.entry" :data-entry-error="entry.errors?.entry ? '' : null" x-text="entry.errors?.entry" class="text-sm text-red-800"></p>
                        <details x-init="$el.open = !!(entry.note || entry.errors?.note)">
                            <summary class="min-h-11 cursor-pointer py-3 text-sm font-semibold">{{ __('clinician.note') }}</summary>
                            <label :for="'procedure-note-' + entry.id" class="sr-only">{{ __('clinician.note') }} <span x-text="entry.name"></span></label>
                            <textarea :id="'procedure-note-' + entry.id" :name="'entries[' + index + '][note]'" x-model="entry.note" maxlength="300" rows="2"
                                :aria-invalid="entry.errors?.note ? 'true' : null" :aria-describedby="entry.errors?.note ? 'procedure-note-error-' + entry.id : null"
                                class="mb-1 min-h-11 w-full rounded-xl border-slate-400"></textarea>
                            <p :id="'procedure-note-error-' + entry.id" x-show="entry.errors?.note" x-text="entry.errors?.note" class="text-sm text-red-800"></p>
                        </details>
                    </li>
                </template>
            </ul>

            <div class="grid gap-x-6 sm:grid-cols-2">
                @foreach ($groups as $group)
                    <details x-init="if (matchMedia('(min-width: 640px)').matches) $el.open = true" class="border-t border-slate-200">
                        <summary class="min-h-11 cursor-pointer py-3 text-sm font-semibold">{{ __('clinician.shortcuts.'.$group['key']) }}</summary>
                        <div class="mb-3 flex flex-wrap gap-2">
                            @foreach ($group['items'] as $item)
                                @php($shortcut = Js::from($shortcuts[$item['key']]))
                                <button type="button" @click="toggleShortcut({{ $shortcut }})"
                                    :aria-pressed="(selectedIndex({{ $shortcut }}) >= 0).toString()"
                                    :disabled="atLimit && selectedIndex({{ $shortcut }}) < 0"
                                    class="min-h-11 rounded-xl border border-slate-300 px-3 text-left text-sm hover:bg-brand-soft aria-pressed:border-brand-primary aria-pressed:bg-brand-soft aria-pressed:font-semibold disabled:opacity-50">{{ $shortcuts[$item['key']]['name'] }}</button>
                            @endforeach
                        </div>
                    </details>
                @endforeach
            </div>
        </section>

        <noscript>
            @if ($errors->any())
                <ul role="alert" class="list-disc space-y-1 pl-5 text-sm text-red-800">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            <p id="fallback-choose">{{ __('clinician.choose') }}</p>
            @foreach ([$common, $other] as $group)
                <fieldset class="space-y-3">
                    <legend class="text-xl font-semibold">{{ $loop->first ? __('clinician.fast') : __('clinician.other') }}</legend>
                    @foreach ($group as $procedure)
                        @php($entry = $entries->firstWhere('slug', $procedure->slug))
                        <div class="rounded-xl border border-slate-300 p-3">
                            <label class="flex min-h-11 items-center gap-3 font-semibold">
                                <input type="checkbox" name="selected[]" value="{{ $procedure->slug }}" @checked($entry) aria-describedby="fallback-choose" class="h-5 w-5 rounded text-brand-primary">
                                {{ $catalogue[$procedure->slug]['name'] }}
                            </label>
                            <label for="fallback-note-{{ $procedure->id }}" class="block text-sm font-semibold">{{ __('clinician.note') }} · {{ $catalogue[$procedure->slug]['name'] }}</label>
                            <input id="fallback-note-{{ $procedure->id }}" name="entry_notes[{{ $procedure->slug }}]" value="{{ $entry['note'] ?? '' }}"
                                maxlength="300" class="mt-2 min-h-11 w-full rounded-xl border-slate-400">
                        </div>
                    @endforeach
                </fieldset>
            @endforeach
        </noscript>

        <details x-ref="dentalDetails" x-cloak x-show="entries.length || showAll || {{ Js::from($errors->has('dental') || $errors->has('dental.*')) }}"
            @if ($errors->has('dental') || $errors->has('dental.*')) open @endif
            class="rounded-xl border border-slate-300 px-4 sm:px-5">
            <summary class="min-h-11 cursor-pointer py-3 font-semibold">{{ __('clinician.dental.heading') }}</summary>
            <div class="space-y-4 pb-4">
                <x-clinician-field-error field="dental" />
                <label class="inline-flex min-h-11 cursor-pointer items-center gap-3">
                    <input type="checkbox" x-model="showAll" class="h-5 w-5 rounded text-brand-primary">
                    <span>{{ __('clinician.dental.show_all') }}</span>
                </label>
                @foreach ($dentalFields as $field => $settings)
                    <x-clinician-dental-field :field="$field" :value="$dental[$field]" :type="$settings['type'] ?? 'text'"
                        :options="$settings['options'] ?? []" :hint="$settings['hint'] ?? null" :maxlength="$settings['maxlength'] ?? null" />
                @endforeach
            </div>
        </details>

        @foreach (['circumstances' => 3, 'notes' => 4] as $field => $rows)
            <div>
                <label for="{{ $field }}" class="block font-semibold">{{ __('clinician.'.$field) }}</label>
                <textarea id="{{ $field }}" name="{{ $field }}" maxlength="500" rows="{{ $rows }}"
                    @if ($demo || $errors->has($field)) aria-describedby="{{ trim(($demo ? 'demo-data-help ' : '').($errors->has($field) ? $field.'-error' : '')) }}" @endif
                    @if ($errors->has($field)) aria-invalid="true" @endif
                    class="mt-2 w-full rounded-xl border-slate-400">{{ $value($field, $previous[$field] ?? '') }}</textarea>
                <x-clinician-field-error :field="$field" />
            </div>
        @endforeach
        @if ($demo)
            <p id="demo-data-help" class="text-sm text-slate-600">{{ __('clinician.demo_data_help') }}</p>
        @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="first_name" class="block font-semibold">{{ __('clinician.first_name') }}</label>
                <input id="first_name" name="first_name" value="{{ $value('first_name', $previous['firstName'] ?? '') }}" maxlength="40" autocomplete="given-name"
                    @if ($errors->has('first_name')) aria-invalid="true" aria-describedby="first_name-error" @endif
                    class="mt-2 min-h-11 w-full rounded-xl border-slate-400">
                <x-clinician-field-error field="first_name" />
            </div>
            <div>
                <label for="date" class="block font-semibold">{{ __('clinician.date') }}</label>
                <input id="date" name="date" value="{{ $value('date', $date) }}" inputmode="numeric" maxlength="10" placeholder="{{ __('wizard.date_placeholder') }}"
                    aria-describedby="date-hint{{ $errors->has('date') ? ' date-error' : '' }}" @if ($errors->has('date')) aria-invalid="true" @endif
                    class="mt-2 min-h-11 w-full rounded-xl border-slate-400">
                <p id="date-hint" class="mt-2 text-sm text-slate-600">{{ __('wizard.date_hint') }}</p>
                <x-clinician-field-error field="date" />
            </div>
        </div>

        <div>
            <p id="consent-help" class="text-sm text-slate-600">{{ __('clinician.consent_help') }}</p>
            <label for="consent" class="mt-2 flex min-h-11 cursor-pointer items-start gap-3 py-2">
                <input id="consent" name="consent" type="checkbox" value="1" @checked($consent)
                    aria-describedby="consent-help{{ $errors->has('consent') ? ' consent-error' : '' }}" @if ($errors->has('consent')) aria-invalid="true" @endif
                    class="mt-1 h-5 w-5 rounded text-brand-primary">
                <span>{{ __('clinician.consent') }}</span>
            </label>
            <x-clinician-field-error field="consent" />
        </div>

        <button type="submit" :disabled="!canSubmit" class="min-h-12 w-full rounded-xl bg-brand-primary px-7 py-3 font-semibold text-white hover:bg-blue-800 disabled:opacity-50 sm:w-auto">
            <span x-show="!submitting">{{ __('clinician.preview') }}</span>
            <span x-cloak x-show="submitting">{{ __('clinician.loading') }}</span>
        </button>
    </form>
    <dialog x-ref="overlay" aria-labelledby="clinician-loading-title" @cancel.prevent @keydown.tab.prevent="$refs.loadingTitle.focus()"
        class="clinician-loading fixed inset-0 m-0 h-full max-h-none w-full max-w-none grid-cols-1 place-items-center overflow-y-auto bg-brand-soft px-6 py-8 text-center text-brand-ink open:grid">
        <div class="mx-auto w-full max-w-md">
            <svg viewBox="0 0 160 160" fill="none" aria-hidden="true" focusable="false" class="mx-auto mb-7 size-32 sm:size-40">
                <defs>
                    <linearGradient id="clinician-enamel" x1="52" y1="44" x2="105" y2="116" gradientUnits="userSpaceOnUse">
                        <stop stop-color="#fff"/>
                        <stop offset="1" stop-color="#e1f3f5"/>
                    </linearGradient>
                    <linearGradient id="clinician-shine" x1="45" x2="76" y1="0" y2="0" gradientUnits="userSpaceOnUse">
                        <stop stop-color="#fff" stop-opacity="0"/>
                        <stop offset=".5" stop-color="#fff"/>
                        <stop offset="1" stop-color="#fff" stop-opacity="0"/>
                    </linearGradient>
                    <clipPath id="clinician-tooth">
                        <path d="M80 49c-12 0-17-9-28-3-15 8-11 27-4 40 6 11 5 31 16 31 9 0 8-27 16-27s7 27 16 27c11 0 10-20 16-31 7-13 11-32-4-40-11-6-16 3-28 3Z"/>
                    </clipPath>
                </defs>
                <circle cx="80" cy="80" r="67" class="stroke-brand-primary/15" stroke-width="2"/>
                <circle cx="80" cy="80" r="67" class="clinician-loading-ring stroke-brand-primary" stroke-width="3"
                    pathLength="100" stroke-dasharray="31 69" stroke-linecap="round" transform="rotate(-130 80 80)"/>
                <circle cx="80" cy="80" r="55" class="fill-brand-secondary/10"/>
                <g clip-path="url(#clinician-tooth)">
                    <path d="M39 39h82v82H39z" fill="url(#clinician-enamel)"/>
                    <path d="M43 32h35l-25 90H18z" fill="url(#clinician-shine)" class="clinician-loading-shine"/>
                </g>
                <path d="M80 49c-12 0-17-9-28-3-15 8-11 27-4 40 6 11 5 31 16 31 9 0 8-27 16-27s7 27 16 27c11 0 10-20 16-31 7-13 11-32-4-40-11-6-16 3-28 3ZM68 56c7 5 17 6 24 1"
                    class="stroke-brand-primary" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M120 32c0 5 3 8 8 8-5 0-8 3-8 8 0-5-3-8-8-8 5 0 8-3 8-8Z"
                    class="clinician-loading-sparkle fill-brand-secondary" />
            </svg>
            <h2 id="clinician-loading-title" x-ref="loadingTitle" tabindex="-1" class="text-balance text-2xl font-semibold tracking-tight focus-visible:!outline-none sm:text-3xl">{{ __('clinician.loading') }}</h2>
            <p class="mt-3 text-sm font-medium tabular-nums text-slate-600" x-text="elapsedLabel"></p>
            <p role="status" aria-live="polite" aria-atomic="true" class="mt-2 font-semibold" x-text="progressStep"></p>
            <p class="clinician-loading-quote mx-auto mt-8 min-h-16 max-w-xs border-t border-brand-primary/20 pt-5 text-sm italic leading-relaxed text-slate-600"
                x-text="progressQuote"></p>
        </div>
    </dialog>
</div>
@endsection
