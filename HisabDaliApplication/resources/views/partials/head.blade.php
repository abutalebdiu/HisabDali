{{-- Shared <head> lines for every layout: fonts, CSS (Vite build or the Tailwind CDN before "npm run build"). --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title ? $title.' · ' : '' }}{{ __('ui.app_name') }}</title>
@if (filled($description ?? null))<meta name="description" content="{{ $description }}">@endif
@include('partials.brand-icons')
@if ($share ?? false)
{{-- What Facebook, WhatsApp and the like show when somebody passes the link on. --}}
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ __('ui.app_name') }}">
<meta property="og:title" content="{{ $title ? $title.' · ' : '' }}{{ __('ui.app_name') }}">
<meta property="og:description" content="{{ filled($description ?? null) ? $description : __('site.tagline') }}">
<meta property="og:image" content="{{ asset('brand/share.png') }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
@endif

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;500;600;700&display=swap" rel="stylesheet">

@if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
    @vite(['resources/css/app.css', 'resources/js/app.js'])
@else
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <style type="text/tailwindcss">
        @include('partials.ui-styles')
    </style>
@endif
