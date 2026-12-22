{{-- M20.02 The buyer asks HisabDali to decide about one seller's part of an order. Needs $part, $basis, $choices, $most, $left. Added by hand (batch 16). --}}
@php use App\Modules\Disputes\Support\DisputeSettings; use App\Support\Display; $hours = fn (string $key) => Display::number((int) DisputeSettings::get($key)); @endphp
<x-layouts.shop :title="__('dispute.buyer.ask')">
    <div class="mx-auto max-w-2xl space-y-5">
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <h1 class="text-xl font-bold text-gray-900">{{ __('dispute.buyer.ask') }}</h1>
            <p class="mt-1 text-gray-700">{{ $part->business?->name }} · <span class="font-mono">{{ $part->number }}</span></p>
            <p class="mt-1 text-sm text-gray-600">{{ __('dispute.sources.'.$basis['source']) }}@if ($basis['return']) <span class="font-mono">{{ $basis['return']->number }}</span>@endif</p>
            <p class="mt-3 text-sm text-gray-600">{{ __('dispute.buyer.help', ['answer' => $hours('answer_hours'), 'decide' => $hours('decide_hours')]) }}</p>
            @if ($part->isOnline())<p class="mt-1 text-sm text-gray-600">{{ __('dispute.buyer.money_waits') }}</p>@endif
            @error('dispute')<p class="mt-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror
            @if ($choices === [])
                <p class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('dispute.errors.not_possible') }}</p>
            @else
                <form method="POST" action="{{ route('shop.order.dispute.store', [$part->shopOrder->number, $part->number]) }}" enctype="multipart/form-data" class="mt-4 space-y-4" novalidate>
                    @csrf
                    @include('disputes::partials.wants', ['lines' => $part->lines])
                    @include('disputes::partials.words', ['id' => 'new'])
                    <button type="submit" class="btn-primary h-12">{{ __('dispute.buyer.send') }}</button>
                </form>
            @endif
        </section>
        <a href="{{ route('shop.order', $part->shopOrder->number) }}#{{ $part->number }}" class="btn-secondary h-12 justify-center">{{ __('dispute.buyer.back_order') }}</a>
    </div>
</x-layouts.shop>
