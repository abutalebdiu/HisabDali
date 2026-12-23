{{-- M39.01 What to look at, said and not refused. Needs $warnings (Warnings::of). Added by hand (batch 24). --}}
@if ($warnings !== [])
    <div class="mb-4 max-w-3xl rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="note">
        <p class="font-medium">{{ __('rentals.warnings.title') }}</p>
        <ul class="ml-4 list-disc">@foreach ($warnings as $words)<li>{{ $words }}</li>@endforeach</ul>
    </div>
@endif
