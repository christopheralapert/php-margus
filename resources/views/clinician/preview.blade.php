@extends('layouts.patient')
@section('content')
<h1 class="text-3xl font-semibold">{{ $doc->title() }}</h1>
@include('wizard.personal-details')
<p class="mt-6 rounded-xl border border-amber-300 bg-amber-50 p-4">{{ __('clinician.disclaimer') }}</p>
@if ($doc->showDraftMarks())<p class="mt-4">{{ __('wizard.draft') }}</p>@endif
<div class="mt-8 flex flex-wrap gap-4">
    <form method="POST" action="{{ route('clinician.pdf') }}">@csrf<input type="hidden" name="token" value="{{ $token }}"><input type="hidden" name="format" value="a5"><button class="min-h-12 rounded-xl bg-brand-primary px-6 py-3 font-semibold text-white">{{ __('clinician.download') }}</button></form>
    <form method="POST" action="{{ route('clinician.pdf') }}">@csrf<input type="hidden" name="token" value="{{ $token }}"><input type="hidden" name="format" value="trifold"><button class="min-h-12 rounded-xl border border-brand-primary px-6 py-3 font-semibold">{{ __('clinician.download_trifold') }}</button></form>
    <a href="{{ route('clinician.create') }}" class="inline-flex min-h-11 items-center underline">{{ __('clinician.edit') }}</a>
</div>
@include('leaflet._content')
@endsection
