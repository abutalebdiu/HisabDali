{{-- M49.03 Why no loan can be given, and what the society sends to HisabDali. No form: nothing here sends anything. Needs $why (LoanGate::why, not empty). Added by hand (batch 30). --}}
<section class="card mb-4 border-l-4 border-amber-400" aria-labelledby="coop-loans-shut">
    <h2 id="coop-loans-shut" class="text-lg font-semibold">{{ __('coop_loans.shut.title') }}</h2>
    <p class="mt-1 text-gray-800">{{ $why }}</p>
    <p class="mt-1 text-sm text-gray-700">{{ __('coop_loans.shut.still') }}</p>
    <h3 class="mt-4 font-semibold">{{ __('coop_loans.shut.reason_title') }}</h3>
    <p class="mt-1 text-sm text-gray-700">{{ __('coop_loans.shut.reason') }}</p>
    <h3 class="mt-4 font-semibold">{{ __('coop_loans.shut.send_title') }}</h3>
    <ul class="mt-1 list-disc space-y-1 pl-5 text-sm text-gray-700">@foreach ((array) __('coop_loans.shut.send') as $line)<li>{{ $line }}</li>@endforeach</ul>
    <p class="mt-2 text-sm text-gray-700">{{ __('coop_loans.shut.send_how') }}</p>
</section>
