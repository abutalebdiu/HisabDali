{{-- M20.01 What a complaint is about, for the seller and HisabDali. Needs $complaint, $orderUrl (or null) and, for a service (batch 23), $bookingUrl (or null); the provider does not see the mobile. Added by hand (batch 15). --}}
@php use App\Support\Display; $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—'; @endphp
<section class="card text-sm">
    <dl class="space-y-2">
        <div><dt class="text-gray-500">{{ __('complaint.about') }}</dt><dd class="font-medium">{{ $complaint->kindLabel() }}</dd></div>
        @if ($complaint->order)<div><dt class="text-gray-500">{{ __('complaint.order') }}</dt><dd>@if ($orderUrl)<a href="{{ $orderUrl }}" class="font-mono underline">{{ $complaint->order->number }}</a>@else<span class="font-mono">{{ $complaint->order->number }}</span>@endif · {{ $complaint->order->stateLabel() }}</dd></div>@endif
        @if ($complaint->booking)<div><dt class="text-gray-500">{{ $complaint->says('order') }}</dt><dd>@if ($bookingUrl ?? null)<a href="{{ $bookingUrl }}" class="font-mono underline">{{ $complaint->booking->number }}</a>@else<span class="font-mono">{{ $complaint->booking->number }}</span>@endif · {{ $complaint->booking->words() }}</dd></div>@endif
        @if ($complaint->isService())<div><dt class="text-gray-500">{{ __('complaint_service.by') }}</dt><dd>{{ $complaint->says('sides.'.$complaint->by_side) }}</dd></div>@endif
        <div><dt class="text-gray-500">{{ $complaint->says('person') }}</dt><dd>{{ $complaint->person_name }}@unless ($complaint->isService() && ! request()->routeIs('admin.*')) · {{ Display::digits($complaint->maskedMobile()) }}@endunless</dd></div>
        <div><dt class="text-gray-500">{{ __('complaint.opened') }}</dt><dd>{{ $time($complaint->opened_at) }}</dd></div>
        @if ($complaint->isOpen())<div><dt class="text-gray-500">{{ __('complaint.due') }}</dt><dd @class(['text-rose-700 font-medium' => $complaint->isLate()])>{{ $time($complaint->due_by) }}</dd></div>@endif
        @if ($complaint->result)<div><dt class="text-gray-500">{{ __('complaint.fields.result') }}</dt><dd>{{ $complaint->says('results.'.$complaint->result) }}</dd></div>@endif
    </dl>
</section>
