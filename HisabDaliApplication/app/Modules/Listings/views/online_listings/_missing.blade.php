{{-- M15.12 What must be there before it can go online. Needs $missing and $onlineListing. Added by hand (batch 12). --}}
@if ($missing !== [])
    <div class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <p class="font-medium">{{ __('online_listings.missing_title') }}</p>
        <ul class="mt-1 list-disc pl-5">
            @foreach ($missing as $text)<li>{{ $text }}</li>@endforeach
        </ul>
    </div>
@endif
