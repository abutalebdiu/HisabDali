{{-- M20.01 One complaint for the seller. Needs $complaint, $messages. Added by hand (batch 15). --}}
<x-layouts.panel :title="$complaint->number">
    <a href="{{ route('panel.complaints.index') }}" class="btn-link !px-0">← {{ __('complaint.title') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold sm:text-2xl"><span class="font-mono">{{ $complaint->number }}</span> @include('complaints::partials.state')</h1>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card">@include('complaints::partials.thread', ['viewer' => 'seller', 'photoRoute' => 'panel.complaints.photo'])</section>
            @if ($complaint->isOpen())
                @allowed('commerce.seller.order.update')
                <form method="POST" action="{{ route('panel.complaints.write', $complaint->number) }}" enctype="multipart/form-data" class="card space-y-3" novalidate>
                    @csrf
                    <p class="text-sm text-gray-600">{{ __('complaint.panel.'.($complaint->support_since ? 'answer_support' : 'answer_help')) }}</p>
                    @include('complaints::partials.words', ['id' => 'answer', 'label' => __('complaint.panel.answer')])
                    <button type="submit" class="btn-primary">{{ __('complaint.panel.send') }}</button>
                </form>
                @endallowed
            @endif
        </div>
        <aside>@include('complaints::partials.facts', ['orderUrl' => $complaint->order ? route('panel.seller_orders.show', $complaint->order) : null])</aside>
    </div>
</x-layouts.panel>
