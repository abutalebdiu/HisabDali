{{-- M15.10 Which ones were refused by the last step, and why (session listing_bulk). Added by hand (batch 12). --}}
@if (session('listing_bulk'))
    <div class="card !p-4 mb-4 border-amber-200 bg-amber-50 text-sm text-amber-900" role="status">
        <p class="font-medium">{{ __('listing_bulk.result.why_title') }}</p>
        <ul class="mt-1 list-disc pl-5 space-y-0.5">
            @foreach (session('listing_bulk.refused', []) as $row)
                <li>@if ($row['name'] !== '—')<span class="font-medium">{{ $row['name'] }}:</span> @endif{{ $row['why'] }}</li>
            @endforeach
        </ul>
        @if (session('listing_bulk.more', 0) > 0)
            <p class="mt-1">{{ __('listing_bulk.result.more', ['n' => \App\Support\Display::number(session('listing_bulk.more'))]) }}</p>
        @endif
    </div>
@endif
