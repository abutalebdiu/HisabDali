{{-- M79.02 Head of the pages for paper: styles only. Needs $title, $landscape. Added by hand (batch 18). --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $title }}</title>
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;500;600;700&display=swap" rel="stylesheet">
@if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
    @vite(['resources/css/app.css'])
@else
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <style type="text/tailwindcss">
        @include('partials.ui-styles')
    </style>
@endif
<style>@page { size: A4 {{ $landscape ? 'landscape' : 'portrait' }}; margin: 10mm; } tr { break-inside: avoid; }</style>
