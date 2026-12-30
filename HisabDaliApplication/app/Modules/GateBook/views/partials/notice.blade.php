{{-- M50.06 The words of the notice for the gate, and that a lawyer has not seen them yet. Needs $business. Added by hand (batch 51). --}}
<section class="card mb-5 max-w-2xl">
    <h2 class="font-semibold">{{ __('gate_book.notice.title') }}</h2>
    <p class="mt-1 text-sm text-gray-600">{{ __('gate_book.notice.help') }}</p>
    <p class="mt-2 inline-block rounded bg-amber-50 px-2 py-1 text-sm text-amber-900">{{ __('gate_book.notice.draft') }}</p>
    <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">@foreach (\App\Modules\GateBook\Support\GateBook::notice($business) as $line)<li>{{ $line }}</li>@endforeach</ul>
    <p class="mt-3"><a href="{{ route('panel.gate_book.notice') }}" class="btn-secondary">{{ __('gate_book.notice.print') }}</a></p>
</section>
