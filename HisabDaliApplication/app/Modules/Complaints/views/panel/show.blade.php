{{-- M20.01 One complaint for the seller, or for the provider of a service (M81.15, batch 23). Needs $complaint, $messages, $mayAnswer and $mayReopen (what this business wrote itself). Added by hand (batch 15). --}}
@php $own = $complaint->isBy('seller'); $service = $complaint->isService(); @endphp
<x-layouts.panel :title="$complaint->number">
    <a href="{{ route('panel.complaints.index') }}" class="btn-link !px-0">← {{ __('complaint.title') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold sm:text-2xl"><span class="font-mono">{{ $complaint->number }}</span> @include('complaints::partials.state')</h1>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card">@include('complaints::partials.thread', ['viewer' => 'seller', 'photoRoute' => 'panel.complaints.photo'])</section>
            @includeIf('service_warranty::partials.comp_told', ['side' => 'provider'])
            @if ($complaint->isOpen() && $mayAnswer)
                <form method="POST" action="{{ route('panel.complaints.write', $complaint->number) }}" enctype="multipart/form-data" class="card space-y-3" novalidate>
                    @csrf
                    <p class="text-sm text-gray-600">{{ $complaint->says('panel.'.($complaint->support_since ? 'answer_support' : 'answer_help')) }}</p>
                    @include('complaints::partials.words', ['id' => 'answer', 'service' => $service, 'label' => $own ? __('complaint_service.panel.write') : __('complaint.panel.answer')])
                    <button type="submit" class="btn-primary">{{ __('complaint.panel.send') }}</button>
                </form>
                @if ($own)
                    <form method="POST" action="{{ route('panel.complaints.solve', $complaint->number) }}" class="card flex flex-wrap items-center gap-3">
                        @csrf
                        <button type="submit" class="btn-secondary">{{ __('complaint.buyer.solve') }}</button>
                        <span class="text-xs text-gray-500">{{ __('complaint.buyer.solve_help') }}</span>
                    </form>
                @endif
            @elseif ($mayReopen && $mayAnswer)
                <details class="card">
                    <summary class="cursor-pointer text-sm font-medium">{{ __('complaint.buyer.reopen') }}</summary>
                    <form method="POST" action="{{ route('panel.complaints.reopen', $complaint->number) }}" enctype="multipart/form-data" class="mt-3 space-y-3" novalidate>
                        @csrf
                        @include('complaints::partials.words', ['id' => 'reopen', 'service' => $service])
                        <button type="submit" class="btn-secondary">{{ __('complaint.buyer.reopen') }}</button>
                    </form>
                </details>
            @endif
        </div>
        <aside>@include('complaints::partials.facts', ['orderUrl' => $complaint->order ? route('panel.seller_orders.show', $complaint->order) : null, 'bookingUrl' => $complaint->booking ? route('panel.service_bookings.show', $complaint->booking->number) : null])</aside>
    </div>
</x-layouts.panel>
