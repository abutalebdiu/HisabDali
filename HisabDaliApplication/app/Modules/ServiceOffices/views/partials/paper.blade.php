{{-- M81.16 The sheet of paper of an office (A4 or a phone), as the paper of a bill (service_bills::print). Needs $title, $back and $slot. Added by hand (batch 48). --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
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
    <style>@page { size: A4; margin: 14mm; }</style>
</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-4xl p-4 sm:p-8 print:p-0">
        <div class="mb-6 flex items-center justify-between gap-3 print:hidden"><a href="{{ $back }}" class="btn-link !px-0 text-sm">← {{ $office->name }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('service_bill.print') }}</button></div>
        @include($sheet)
    </main>
</body>
</html>
