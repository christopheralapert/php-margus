@extends('layouts.patient')

@section('title', $doc->title())

@section('content')
    <h1 class="text-3xl font-semibold">{{ $doc->title() }}</h1>
    <p class="mt-4 text-sm text-slate-600">
        {{ __('clinician.share_valid_until', ['date' => $expiresAt->format('d.m.Y')]) }}
    </p>

    @include('leaflet._dentist-instructions')
    @include('leaflet._content')
@endsection
