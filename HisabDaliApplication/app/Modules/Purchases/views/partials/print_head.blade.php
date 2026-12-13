{{-- M11 Styles for the print pages (same as the panel: built CSS when present, else Tailwind from the CDN). Written by hand (batch 4). --}}
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;500;600;700&display=swap" rel="stylesheet">
@if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
    @vite(['resources/css/app.css'])
@else
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <style type="text/tailwindcss">
        @include('partials.ui-styles')
    </style>
@endif
<style>body { font-family: 'Noto Sans Bengali', sans-serif; } @media print { @page { margin: 12mm; } }</style>
