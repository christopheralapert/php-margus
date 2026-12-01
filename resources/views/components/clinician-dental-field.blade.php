@props(['field', 'value' => '', 'options' => [], 'type' => 'text', 'hint' => null, 'maxlength' => null])

@php
    $key = 'dental.'.$field;
    $id = 'dental-'.$field;
    $name = 'dental['.$field.']';
    $label = __('clinician.dental.'.$field);
    $invalid = $errors->has($key);
    $description = trim(($hint ? $id.'-hint' : '').' '.($invalid ? $id.'-error' : ''));
    $controlClass = 'mt-2 min-h-11 w-full rounded-xl border-slate-400';
@endphp

<fieldset x-cloak x-show="showField('{{ $field }}')" :disabled="!showField('{{ $field }}')" class="min-w-0">
    @if ($type === 'radio')
        <legend class="font-semibold">{{ $label }}</legend>
        <div class="mt-1 flex flex-wrap gap-x-4">
            @foreach (['' => __('clinician.dental.unspecified')] + $options as $option => $text)
                <label class="inline-flex min-h-11 cursor-pointer items-center gap-2">
                    <input type="radio" name="{{ $name }}" value="{{ $option }}" @checked($value === $option)
                        @if ($invalid) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
                        class="h-4 w-4 text-brand-primary">
                    <span>{{ $text }}</span>
                </label>
            @endforeach
        </div>
    @else
        <label for="{{ $id }}" class="block font-semibold">{{ $label }}</label>
        @if ($type === 'select')
            <select id="{{ $id }}" name="{{ $name }}" class="{{ $controlClass }}"
                @if ($invalid) aria-invalid="true" aria-describedby="{{ $description }}" @endif>
                <option value="">{{ __('clinician.dental.unspecified') }}</option>
                @foreach ($options as $option => $text)
                    <option value="{{ $option }}" @selected($value === $option)>{{ $text }}</option>
                @endforeach
            </select>
        @elseif ($type === 'textarea')
            <textarea id="{{ $id }}" name="{{ $name }}" class="{{ $controlClass }}" rows="2" maxlength="{{ $maxlength }}"
                @if ($description) aria-describedby="{{ $description }}" @endif @if ($invalid) aria-invalid="true" @endif>{{ $value }}</textarea>
        @else
            <input id="{{ $id }}" name="{{ $name }}" class="{{ $controlClass }}" value="{{ $value }}" @if ($maxlength) maxlength="{{ $maxlength }}" @endif
                @if ($description) aria-describedby="{{ $description }}" @endif @if ($invalid) aria-invalid="true" @endif>
        @endif
    @endif
    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1 text-sm text-slate-600">{{ $hint }}</p>
    @endif
    <x-clinician-field-error :field="$key" :id="$id.'-error'" />
</fieldset>
