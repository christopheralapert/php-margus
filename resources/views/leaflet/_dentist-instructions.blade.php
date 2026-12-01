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
