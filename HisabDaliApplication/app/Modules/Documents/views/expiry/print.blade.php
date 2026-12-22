{{--
    M34.04 The expiry list on paper (A4), with the filters of the page it was
    opened from. A plain page without menus. Added by hand (batch 11).
--}}
@php
    use App\Support\Display;
    use App\Modules\Documents\Support\DocumentOwners;

    $state = $filters['state'];
    $stateLabel = match (true) {
        $state === '' => __('documents.expiry.states.start'),
        ctype_digit($state) => __('documents.expiry.states.within', ['days' => Display::number($state)]),
        default => __('documents.expiry.states.'.$state),
    };
    $about = array_filter([
        $stateLabel,
        $filters['kind'] !== '' ? \App\Models\Document::kindLabel($filters['kind']) : null,
        $filters['owner_type'] !== '' ? __('documents.owner_types.'.$filters['owner_type']) : null,
        $filters['q'] !== '' ? '"'.$filters['q'].'"' : null,
    ]);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('documents.expiry.title') }} · {{ $business->name }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;500;600;700&display=swap" rel="stylesheet">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css'])
    @else
        <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
        <style type="text/tailwindcss">
            @include('partials.ui-styles')
        </style>
    @endif
    <style>@page { size: A4; margin: 14mm; } tr { break-inside: avoid; }</style>
</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="max-w-4xl mx-auto p-4 sm:p-8 print:p-0">
        <div class="flex items-center justify-between gap-3 mb-6 print:hidden">
            <a href="{{ $back }}" class="btn-link !px-0 text-sm">← {{ __('documents.expiry.title') }}</a>
            <button type="button" class="btn-primary" onclick="window.print()">{{ __('documents.expiry.print') }}</button>
        </div>

        <header class="border-b border-gray-300 pb-3 mb-4">
            <p class="text-lg font-semibold">{{ $business->name }}</p>
            <p class="font-medium">{{ __('documents.expiry.title') }}: {{ implode(' · ', $about) }}</p>
            <p class="text-sm text-gray-600">{{ __('documents.expiry.printed_on', ['date' => Display::date(now('Asia/Dhaka'))]) }} · {{ __('documents.expiry.count', ['count' => Display::number((string) $documents->count())]) }}</p>
        </header>

        @if ($documents->isEmpty())
            <p class="text-gray-600">{{ __('documents.expiry.none') }}</p>
        @else
            <table class="w-full text-sm">
                <thead class="text-left border-b border-gray-300">
                    <tr>
                        <th class="py-1.5 pr-3">{{ __('documents.fields.title') }}</th>
                        <th class="py-1.5 pr-3">{{ __('documents.fields.number') }}</th>
                        <th class="py-1.5 pr-3">{{ __('documents.fields.owner') }}</th>
                        <th class="py-1.5 pr-3">{{ __('documents.fields.expires_on') }}</th>
                        <th class="py-1.5">{{ __('documents.expiry.days_left') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($documents as $document)
                        @php
                            $owner = $owners[$document->documentable_type.':'.$document->documentable_id] ?? null;
                            $left = $document->daysLeft();
                        @endphp
                        <tr class="border-b border-gray-200 align-top">
                            <td class="py-1.5 pr-3">{{ $document->displayTitle() }}@if ($document->title)<span class="block text-xs text-gray-500">{{ $document::kindLabel((string) $document->kind) }}</span>@endif</td>
                            <td class="py-1.5 pr-3">{{ Display::digits((string) $document->number) }}</td>
                            <td class="py-1.5 pr-3">{{ DocumentOwners::label($owner) }}</td>
                            <td class="py-1.5 pr-3 whitespace-nowrap">{{ $document->expires_on ? Display::date($document->expires_on) : __('documents.expiry.no_date') }}</td>
                            <td class="py-1.5 whitespace-nowrap">@if ($left !== null){{ $left < 0 ? __('documents.expiry.over', ['days' => Display::number((string) abs($left))]) : ($left === 0 ? __('documents.expiry.today') : __('documents.expiry.left', ['days' => Display::number((string) $left)])) }}@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </main>
</body>
</html>
