{{-- M61.04 Why no advance can be written, and what the storage sends to HisabDali. No form: nothing here sends anything. Needs $why (AdvanceGate::why, not empty). Added by hand (batch 37). --}}
<section class="card mb-4 border-l-4 border-amber-400" aria-labelledby="sack-advances-shut">
    <h2 id="sack-advances-shut" class="text-lg font-semibold">{{ __('sack_advances.shut.title') }}</h2>
    <p class="mt-1 text-gray-800">{{ $why }}</p>
    <p class="mt-1 text-sm text-gray-700">{{ __('sack_advances.shut.still') }}</p>
    <h3 class="mt-4 font-semibold">{{ __('sack_advances.shut.reason_title') }}</h3>
    <p class="mt-1 text-sm text-gray-700">{{ __('sack_advances.shut.reason') }}</p>
    <h3 class="mt-4 font-semibold">{{ __('sack_advances.shut.send_title') }}</h3>
    <ul class="mt-1 list-disc space-y-1 pl-5 text-sm text-gray-700">@foreach ((array) __('sack_advances.shut.send') as $line)<li>{{ $line }}</li>@endforeach</ul>
    <p class="mt-2 text-sm text-gray-700">{{ __('sack_advances.shut.send_how') }}</p>
</section>
