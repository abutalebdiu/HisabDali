{{--
    Notes after a save that the panel layout does not show: session('info')
    (a list of plain lines, e.g. MSG-M41.02-05 auto-start, MSG-M06.04-02
    list added) and session('offers') (follow-up links, BR-M06.02-05).
    Written by hand.
--}}
@php
    $infoLines = array_values(array_filter((array) session('info', [])));
    $offerLinks = (array) session('offers', []);
@endphp
@if ($infoLines !== [] || $offerLinks !== [])
    <section class="card !p-4 mb-4 border-emerald-200 bg-emerald-50 text-sm text-emerald-900" role="status">
        @foreach ($infoLines as $line)
            <p>{{ $line }}</p>
        @endforeach
        @foreach ($offerLinks as $offer)
            <p class="mt-1">{{ $offer['text'] }} <a href="{{ $offer['url'] }}" class="font-medium underline">{{ __('ui.yes') }}</a></p>
        @endforeach
    </section>
@endif
